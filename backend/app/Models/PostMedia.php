<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PostMedia extends Model
{
    public $timestamps = false;

    protected $table = 'post_media';

    protected $fillable = ['post_id', 'media_type', 'storage_key', 'thumbnail_key', 'mime_type', 'byte_size', 'duration_ms', 'width_px', 'height_px', 'sort_order', 'created_at'];
}
