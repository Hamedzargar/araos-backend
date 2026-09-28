<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class MediaUpload extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $table = 'media_uploads';

    protected $guarded = [];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('uploads')->singleFile();
    }
}
