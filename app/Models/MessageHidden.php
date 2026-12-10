<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MessageHidden extends Model
{
    protected $table = 'message_hidden';

    const UPDATED_AT = null;

    protected $fillable = ['message_id', 'user_id'];
}
