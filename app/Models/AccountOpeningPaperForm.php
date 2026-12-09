<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\PaperForm\PaperFormSchema;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The filled-in old BAJK paper Account Opening Form of one "old" request.
 */
class AccountOpeningPaperForm extends Model
{
    use HasUuids;

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
            'key_word' => 'encrypted',
        ];
    }

    /**
     * @return BelongsTo<AccountOpeningRequest, $this>
     */
    public function accountOpeningRequest(): BelongsTo
    {
        return $this->belongsTo(AccountOpeningRequest::class);
    }

    /**
     * Every field of the form in one array, the Key/Secret Word included. The branch code and name are always those
     * of the branch the request was started for (issue #293), whatever was saved before they became read-only.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        return PaperFormSchema::withAccountCurrency(array_merge($this->data ?? [], $this->branchValues()) + ['key_word' => $this->key_word]);
    }

    /**
     * @return array{branch_code?: string|null, branch_name?: string|null}
     */
    public function branchValues(): array
    {
        $branch = $this->accountOpeningRequest?->branch;

        return $branch === null ? [] : ['branch_code' => $branch->code, 'branch_name' => $branch->name];
    }
}
