<?php
namespace App\Http\Controllers\Api;
use Illuminate\Http\JsonResponse;
class HealthController { public function __invoke(): JsonResponse { return response()->json(['service'=>'PoultryManager API','status'=>'ok']); } }
