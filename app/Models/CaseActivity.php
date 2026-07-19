<?php

namespace App\Models;

use App\Domain\Cases\Enums\ActivityAudience;
use App\Domain\Cases\Enums\ActivityType;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property ActivityType $type
 * @property ActivityAudience $audience
 * @property string $body
 * @property bool $is_important
 * @property bool $is_system
 */
class CaseActivity extends Model
{
    use HasPublicId;

    protected $guarded = ['id', 'public_id'];

    protected function casts(): array
    {
        return [
            'type' => ActivityType::class,
            'audience' => ActivityAudience::class,
            'is_important' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    /** @return BelongsTo<CaseRecord, $this> */
    public function supportCase(): BelongsTo
    {
        return $this->belongsTo(CaseRecord::class, 'case_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
