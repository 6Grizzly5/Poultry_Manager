<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class MortalityRecord extends Model
{
    protected $fillable = ['flock_id','recorded_at','quantity','cause','notes'];
    protected $casts = ['recorded_at' => 'date:Y-m-d'];
}
