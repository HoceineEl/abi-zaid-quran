<?php

namespace App\Providers;

use Filament\Actions\Action;
use Filament\Actions\MountableAction;
use Filament\Pages\Page;
use Filament\Support\Enums\Alignment;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\Columns\Column;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use LaravelPWA\Services\ManifestService;
use Opcodes\LogViewer\Facades\LogViewer;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        FilamentView::registerRenderHook(
            PanelsRenderHook::HEAD_END,
            fn() => view('laravelpwa::meta', ['config' => (new ManifestService)->generate()])
        );


        Page::formActionsAlignment(Alignment::Right);
        MountableAction::configureUsing(function (MountableAction $action) {
            $action->modalFooterActionsAlignment(Alignment::Right)
                ->modalSubmitActionLabel(__('حفظ'))
            ;
        });

        Column::configureUsing(function (Column $column) {
            $column->toggleable();
        });

        DB::prohibitDestructiveCommands(app()->environment('production'));

        Model::unguard();

        LogViewer::auth(fn ($request): bool => (bool) $request->user()?->isAdministrator());
    }
}
