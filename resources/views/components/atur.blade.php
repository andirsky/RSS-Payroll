@props(['tab', 'sub'])
<x-hal judul="Pengaturan" :sub="$sub" aktif="Pengaturan" :jejak="['Pengaturan', $tab]"><x-slot:aksi>{{ $aksi ?? '' }}</x-slot:aksi><x-tab :isi="array_map('route', App\Http\Controllers\PengaturanController::TAB)" :aktif="$tab" />{{ $slot }}</x-hal>
