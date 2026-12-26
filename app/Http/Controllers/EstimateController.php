<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGenerationRequest;
use App\Pixelforge\Estimate;
use App\Pixelforge\Money;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EstimateController extends Controller
{
    /** Only the prompt's length matters for the price, so only the length is sent. */
    public function __invoke(Request $request, PixelforgeClient $pixelforge): JsonResponse
    {
        $input = $request->validate([
            'characters' => ['required', 'integer', 'between:0,'.StoreGenerationRequest::MAX_PROMPT],
            'references' => ['required', 'integer', 'between:0,'.StoreGenerationRequest::MAX_REFERENCES],
            'size' => ['required', Rule::in(StoreGenerationRequest::SIZES)],
            'quality' => ['required', Rule::in(StoreGenerationRequest::QUALITIES)],
        ]);

        try {
            $pricing = $pixelforge->pricing();
        } catch (PixelforgeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        $estimate = Estimate::make(
            $pricing,
            (int) $input['characters'],
            (int) $input['references'],
            $input['size'],
            $input['quality'],
        );

        return response()->json([
            'low' => Money::display($estimate->low),
            'high' => Money::display($estimate->high),
            'max' => Money::display($estimate->max),
        ]);
    }
}
