<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Section extends Model
{
    protected $guarded = [];
    protected $casts = ['content' => 'array', 'warnings' => 'array'];

    public function project() { return $this->belongsTo(Project::class); }
}
