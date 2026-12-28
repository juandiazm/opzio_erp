<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class license_tag extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug'];

    public function licenses()
    {
        return $this->belongsToMany(license::class, 'license_tag_license', 'tag_id', 'license_id')
            ->withTimestamps();
    }
}
