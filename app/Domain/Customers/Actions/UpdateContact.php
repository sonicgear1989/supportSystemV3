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

final readonly class UpdateContact
{
    public function __construct(private RecordAudit $recordAudit) {}

    /** @param array<string, mixed> $input */
    public function __invoke(User $actor, Contact $contact, array $input): Contact
    {
        Gate::forUser($actor)->authorize('update', $contact);

        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:80'],
            'mobile' => ['nullable', 'string', 'max:80'],
            'is_default' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ])->validate();
        $data['is_default'] = (bool) $data['is_default'];
        $data['is_active'] = (bool) $data['is_active'];

        return DB::transaction(function () use ($actor, $contact, $data): Contact {
            /** @var Contact $lockedContact */
            $lockedContact = Contact::query()->lockForUpdate()->findOrFail($contact->getKey());
            Gate::forUser($actor)->authorize('update', $lockedContact);
            /** @var Customer $lockedCustomer */
            $lockedCustomer = Customer::query()->lockForUpdate()->findOrFail($lockedContact->customer_id);

            if ($data['is_default'] === true && $data['is_active'] !== true) {
                throw ValidationException::withMessages([
                    'is_default' => 'The default contact must be active.',
                ]);
            }

            if ($data['is_default'] === true) {
                $lockedCustomer->contacts()->whereKeyNot($lockedContact->getKey())->update([
                    'is_default' => false,
                    'default_customer_id' => null,
                ]);
            }

            $old = $lockedContact->only(array_keys($data));
            $lockedContact->update($data);
            ($this->recordAudit)($actor, 'customer.contact_updated', $lockedContact, $old, $lockedContact->only(array_keys($data)));

            return $lockedContact->refresh();
        });
    }
}
