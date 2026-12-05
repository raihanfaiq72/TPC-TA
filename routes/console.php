<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(\Illuminate\Foundation\Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Jadwal pembaruan harga pasar
|--------------------------------------------------------------------------
|
| Harga diambil sekali sehari. Perintahnya idempoten, sehingga menjalankan
| manual lewat tombol di aplikasi tidak akan membuat data ganda.
|
| Sumber (Info Pangan Jakarta) biasanya menerbitkan harga dengan jeda, jadi
| penjadwalan pagi disertai tombol manual sudah cukup.
|
*/

Schedule::command('harga:perbarui')
    ->dailyAt('08:00')
    ->withoutOverlapping()
    ->onOneServer()
    ->description('Ambil harga pasar terbaru dan catat prakiraan');
