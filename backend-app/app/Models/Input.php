<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
/** Produit / intrant (aliment, vaccin, médicament...). `current_quantity` n'est modifié que par StockService. */
class Input extends Model
{
    protected $fillable = ['exploitation_id','name','category','unit','minimum_quantity'];
    protected $casts = ['current_quantity' => 'float', 'minimum_quantity' => 'float'];
    protected $appends = ['is_low'];
    public function getIsLowAttribute(): bool { return $this->current_quantity <= $this->minimum_quantity; }
    public function movements(): HasMany { return $this->hasMany(StockMovement::class); }
}
