<?php

namespace App\Domain\Customers\Actions;

use App\Domain\Platform\Audit\RecordAudit;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class CreateContact
{
    public function __construct(private RecordAudit $recordAudit) {}

    /** @param array<string, mixed> $input */
    public function __invoke(User $actor, Customer $customer, array $input): Contact
    {
        Gate::forUser($actor)->authorize('manageContacts', $customer);

        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:80'],
            'mobile' => ['nullable', 'string', 'max:80'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ])->validate();
        $data['is_default'] ??= false;
        $data['is_active'] ??= true;
        $data['is_default'] = (bool) $data['is_default'];
        $data['is_active'] = (bool) $data['is_active'];

        return DB::transaction(function () use ($actor, $customer, $data): Contact {
            /** @var Customer $lockedCustomer */
            $lockedCustomer = Customer::query()->lockForUpdate()->findOrFail($customer->getKey());
            Gate::forUser($actor)->authorize('manageContacts', $lockedCustomer);

            if ($data['is_default'] === true && $data['is_active'] !== true) {
                throw ValidationException::withMessages([
                    'is_default' => 'The default contact must be active.',
                ]);
            }

            if ($data['is_default'] === true) {
                $lockedCustomer->contacts()->update([
                    'is_default' => false,
                    'default_customer_id' => null,
                ]);
            }

            $contact = Contact::query()->create([...$data, 'customer_id' => $lockedCustomer->getKey()]);
            ($this->recordAudit)($actor, 'customer.contact_created', $contact, [], $contact->only(array_keys($data)), [
                'customer_id' => $lockedCustomer->public_id,
            ]);

            return $contact;
        });
    }
}
