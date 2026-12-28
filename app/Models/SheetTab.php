<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SheetTab extends Model
{
    protected $fillable = ['sheet_source_id', 'tab_name', 'header_row', 'is_active', 'allow_empty'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'allow_empty' => 'boolean', 'header_row' => 'integer'];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(SheetSource::class, 'sheet_source_id');
    }

    public function tableMappings(): HasMany
    {
        return $this->hasMany(TableMapping::class);
    }
}