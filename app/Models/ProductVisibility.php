<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductVisibility extends Model
{
    protected $table = 'product_visibility';

    protected $primaryKey = 'product_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['product_id', 'is_visible'];

    protected $casts = ['is_visible' => 'boolean'];
}
