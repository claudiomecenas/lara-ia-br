<?php

namespace App\Http\Controllers\Api\Integrations;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Integrations\AiFallbackRequest;
use App\Services\Ai\AiFallbackAlerter;
use Illuminate\Http\JsonResponse;

class AiFallbackController extends Controller
{
    public function __invoke(AiFallbackRequest $request, AiFallbackAlerter $alerter): JsonResponse
    {
        $alerter->report($request->incident());

        return response()->json(['message' => 'Incidente registrado'], 202);
    }
}
