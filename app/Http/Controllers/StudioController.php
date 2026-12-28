<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Enums\StudioSortEnum;
use App\Domain\Catalog\Services\StudioService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudioController extends Controller
{
    public function __construct(
        private readonly StudioService $studioService,
    ) {}

    public function index(Request $request): View
    {
        $sort = $request->enum('sort', StudioSortEnum::class) ?? StudioSortEnum::AnimeCount;
        $studios = $this->studioService->getList($sort, 50);

        return view('main.pages.studios.index', compact('studios', 'sort'));
    }

    public function show(string $slug): View
    {
        $studio = $this->studioService->findBySlug($slug);

        return view('main.pages.studios.show', compact('studio'));
    }
}
