<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Expense extends Model
{
    protected $fillable = ['exploitation_id','flock_id','category','description','amount','spent_at'];
    protected $casts = ['spent_at' => 'date:Y-m-d', 'amount' => 'float'];
}
