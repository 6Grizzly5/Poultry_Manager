<?php
namespace App\Events;
use App\Models\Campaign;
use Illuminate\Foundation\Events\Dispatchable;
class CampaignCreated { use Dispatchable; public function __construct(public Campaign $campaign) {} }
