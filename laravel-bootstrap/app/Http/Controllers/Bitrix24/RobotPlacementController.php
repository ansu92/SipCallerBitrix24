<?php

declare(strict_types=1);

namespace App\Http\Controllers\Bitrix24;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class RobotPlacementController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('bitrix24.robot-placement', [
            'placementOptions' => $request->input('PLACEMENT_OPTIONS', []),
            'currentValues' => data_get($request->input('PLACEMENT_OPTIONS', []), 'current_values', []),
        ]);
    }
}
