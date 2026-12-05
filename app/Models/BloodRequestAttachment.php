<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BloodRequestAttachment extends Model
{
    protected $fillable = ['blood_request_id', 'path', 'original_name', 'mime', 'size', 'uploaded_by'];
}
