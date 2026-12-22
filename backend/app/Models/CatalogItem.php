<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CatalogItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'name',
        'category',
        'sku',
        'price',
        'currency',
        'description',
        'image_url',
        'gallery_urls',
        'stock_quantity',
        'variants',
        'customization_options',
        'extra_fields',
        'is_available',
        'sort_order',
    ];

    protected $casts = [
        'price' => 'float',
        'gallery_urls' => 'array',
        'stock_quantity' => 'integer',
        'variants' => 'array',
        'customization_options' => 'array',
        'extra_fields' => 'array',
        'is_available' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function instagramPosts(): HasMany
    {
        return $this->hasMany(InstagramPost::class);
    }

    public function isInStock(): bool
    {
        if (!$this->is_available) {
            return false;
        }

        return $this->stock_quantity === null || $this->stock_quantity > 0;
    }
}
