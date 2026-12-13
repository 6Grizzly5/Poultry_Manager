<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Revenue extends Model
{
    protected $fillable = ['exploitation_id','flock_id','category','description','amount','received_at'];
    protected $casts = ['received_at' => 'date:Y-m-d', 'amount' => 'float'];
}
