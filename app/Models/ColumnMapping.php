<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ColumnMapping extends Model
{
    public const DATA_TYPES = ['string', 'text', 'integer', 'decimal', 'date', 'datetime', 'boolean'];

    protected $fillable = ['table_mapping_id', 'source_column', 'target_column', 'data_type'];

    public function tableMapping(): BelongsTo
    {
        return $this->belongsTo(TableMapping::class);
    }
}