<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Alert extends Model
{
    protected $fillable = ['exploitation_id','flock_id','alert_type','severity','title','message','resolved_at'];
    protected $casts = ['resolved_at' => 'datetime'];
}
