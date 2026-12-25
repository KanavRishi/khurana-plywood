<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Controllers always pass explicitly validated fields, never the raw request, so mass assignment is open here. */
abstract class BaseModel extends Model
{
    protected $guarded = [];
}
