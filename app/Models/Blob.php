<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $sha256
 * @property string $md5
 * @property int $size
 * @property bool $has_thumbnail
 * @property ?int $width
 * @property ?int $height
 */
class Blob extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['size' => 'integer', 'has_thumbnail' => 'boolean', 'examined_at' => 'datetime', 'used_at' => 'datetime'];

    public function path(): string
    {
        return 'blobs/'.substr($this->sha256, 0, 2).'/'.substr($this->sha256, 2, 2).'/'.$this->sha256;
    }

    public function thumbnailPath(): string
    {
        return 'thumbnails/'.substr($this->sha256, 0, 2).'/'.$this->sha256.'.webp';
    }
}
