<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'price', 'stock', 'sales_prediction', 'sales_prediction_data', 'prediction_updated_at'];

    protected $casts = [
        'sales_prediction_data' => 'array',
        'prediction_updated_at' => 'datetime',
    ];
}
