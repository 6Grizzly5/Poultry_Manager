<?php
namespace App\Events;
use App\Models\Input;
use Illuminate\Foundation\Events\Dispatchable;
class StockLow { use Dispatchable; public function __construct(public Input $input) {} }
