<?php

namespace Unico\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Unico\Core\Concerns\UsesCoreConnection;

/** Una chiamata all'API dell'AI, di una qualunque app della suite (vedi la migration ai_usages). */
class AiUsage extends Model
{
    use UsesCoreConnection;

    public $timestamps = false;

    protected $table = 'ai_usages';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['cost_usd' => 'decimal:6', 'created_at' => 'datetime'];
    }
}
