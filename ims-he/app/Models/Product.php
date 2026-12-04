<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $table = 'products';

    protected $primaryKey = 'product_id';

    public $timestamps = false;

    protected $guarded = [];

    protected $fillable = [
        'category_id',
        'supplier_id',
        'product_name',
        'brand',
        'description',
        'unit_price',
        'cost_price',
        'weight_kg',
        'stock_quantity',
        'reorder_level',
        'minimum_age',
        'image_path',
        'is_active',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'minimum_age' => 'integer',
        'is_active' => 'boolean',
    ];

    public function reviews()
    {
        return $this->hasMany(ProductReview::class, 'product_id', 'product_id');
    }

    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id', 'category_id');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supplier_id', 'supplier_id');
    }

    public function isLowStock(): bool
    {
        return $this->stock_quantity <= $this->reorder_level;
    }

    public function isInStock(): bool
    {
        return $this->stock_quantity > 0;
    }
}
