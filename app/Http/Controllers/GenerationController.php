<?php

namespace App\Http\Controllers;

use App\Actions\Generations\CreateGeneration;
use App\Http\Requests\StoreGenerationRequest;
use App\Http\Resources\GenerationResource;
use App\Models\Generation;
use App\Pixelforge\Money;
use App\Pixelforge\PixelforgeException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GenerationController extends Controller
{
    public function index(Request $request): Response
    {
        $generations = Generation::query()->whereBelongsTo($request->user());

        return Inertia::render('generations/Index', [
            'generations' => GenerationResource::collection(
                (clone $generations)->latest()->latest('id')->paginate(12),
            ),
            'spent' => Money::display((int) (clone $generations)->sum('user_cost')),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('generations/Create', [
            'sizes' => StoreGenerationRequest::SIZES,
            'qualities' => StoreGenerationRequest::QUALITIES,
            'maxPrompt' => StoreGenerationRequest::MAX_PROMPT,
            'maxReferences' => StoreGenerationRequest::MAX_REFERENCES,
        ]);
    }

    public function store(StoreGenerationRequest $request, CreateGeneration $create): RedirectResponse
    {
        /** @var array{prompt: string, size: string, quality: string, reference_images?: list<string>} $input */
        $input = $request->validated();

        try {
            $create->handle($request->user(), $input);
        } catch (PixelforgeException) {
            // No prices means no estimate, and nobody should submit without seeing one.
            throw ValidationException::withMessages([
                'prompt' => 'Prices are unavailable right now. Please try again in a moment.',
            ]);
        }

        return to_route('generations.index');
    }

    public function image(Generation $generation): StreamedResponse
    {
        Gate::authorize('view', $generation);
        abort_if($generation->image_path === null, 404);

        return Storage::response($generation->image_path, headers: [
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
