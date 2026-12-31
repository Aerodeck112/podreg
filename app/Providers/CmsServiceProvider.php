<?php

namespace App\Providers;

use App\Domain\Cms\MediaLibrary;
use App\Domain\Cms\RevisionService;
use App\Models\Category;
use App\Models\Revision;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** CMS module wiring: singletons + the signed preview routes (routes/modules/cms.php). */
class CmsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MediaLibrary::class);
        $this->app->singleton(RevisionService::class);
    }

    public function boot(): void
    {
        // A rich text inside a content block inside a language tab is a deep Livewire path
        // (data.blocks.ro.<id>.data.html.content.N.content.N…): a list in such a text exceeds the default depth of 10.
        if ((int) config('livewire.payload.max_nesting_depth', 10) < 24) {
            config(['livewire.payload.max_nesting_depth' => 24]);
        }

        // Category has no `revisions` relation in the shared model; add it without touching the model file.
        if (! method_exists(Category::class, 'revisions')) {
            Category::resolveRelationUsing('revisions', fn (Category $category) => $category->morphMany(Revision::class, 'revisable')->latest());
        }

        // routes/web.php loads only ['api','crm','shop','chat','ops']; register ours here (idempotent if the lead adds 'cms' later)
        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(function () {
                if (! Route::has('cms.preview')) {
                    require base_path('routes/modules/cms.php');
                }
            });
        }
    }
}
