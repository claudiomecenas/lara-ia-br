<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * How much of the AI one company used in one month: a row of the central database, written only by
 * `App\Support\Ai\AiUsageMeter`.
 *
 * @property int $id
 * @property string $tenant_id
 * @property string $month "2026-12", in the display timezone of the company
 * @property int $messages
 * @property int $input_tokens
 * @property int $output_tokens
 * @property Carbon|null $warned_80_at when the warning of 80% of the cap went out
 * @property Carbon|null $warned_100_at when the warning of the cap went out
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['tenant_id', 'month', 'messages', 'input_tokens', 'output_tokens'])]
class AiUsage extends Model
{
    use CentralConnection;

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'messages' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'warned_80_at' => 'datetime',
            'warned_100_at' => 'datetime',
        ];
    }
}
