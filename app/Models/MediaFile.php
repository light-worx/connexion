<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class MediaFile extends Model
{
    public $table = 'media_files';
    protected $guarded = ['id'];
    protected $casts = ['loop' => 'boolean', 'size' => 'integer'];

    protected static function booted(): void
    {
        // Work out type, size and checksum from the uploaded file.
        static::saving(function (MediaFile $m) {
            if (! $m->file || ! ($m->isDirty('file') || ! $m->hash)) {
                return;
            }
            $path = Storage::disk('local')->path($m->file);
            if (! is_file($path)) {
                return;
            }
            $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $mime = mime_content_type($path) ?: 'application/octet-stream';

            $m->ext  = $ext;
            $m->mime = $mime;
            $m->type = (str_starts_with($mime, 'video/') || in_array($ext, ['mp4', 'webm', 'mov', 'm4v', 'ogv'], true))
                ? 'video' : 'image';
            $m->size = filesize($path);
            $m->hash = hash_file('sha256', $path);
        });

        static::deleting(function (MediaFile $m) {
            if ($m->file) {
                Storage::disk('local')->delete($m->file);
            }
        });
    }
}