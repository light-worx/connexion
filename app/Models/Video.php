<?php

namespace App\Models;

use App\Traits\Taggable;
use Illuminate\Database\Eloquent\Model;

class Video extends Model
{
    use Taggable;
    
    public $table = 'videos';
    protected $guarded = ['id'];
    protected $casts = [
        'videos' => 'array'
    ];
}
