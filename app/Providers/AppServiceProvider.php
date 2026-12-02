<?php

namespace App\Providers;

use App\Models\Activity;
use App\Models\EquipmentGroup;
use App\Models\MeasureUnit;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Admin: kelola pengguna, hapus/pulihkan STO, Sampah. Petugas: input, impor, lengkapi data STO.
        Gate::define('admin', fn (User $user) => $user->isAdmin());

        // Pilihan kegiatan & kelompok alat untuk semua tampilan STO (sekali query per permintaan).
        View::composer(['sto.*', 'rekap', 'laporan.*'], function ($view) {
            $attrs = request()->attributes;
            if (! $attrs->has('sto_options')) {
                $attrs->set('sto_options', [
                    'activityOptions' => Activity::where('is_active', true)->ordered()->pluck('name')->all(),
                    'groupOptions' => EquipmentGroup::where('is_active', true)->ordered()->get(),
                    'unitOptions' => MeasureUnit::where('is_active', true)->orderBy('sort')->orderBy('code')->pluck('code')->all(),
                ]);
            }
            $view->with($attrs->get('sto_options'));
        });
    }
}
