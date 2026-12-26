@props(['nama'])
@php
    $d = [
        'Beranda' => 'M4 11 L12 4 L20 11 V20 H14.5 V14 H9.5 V20 H4 Z',
        'Data Perusahaan' => 'M5 20.5 V4 H15 V20.5 M15 10 H19.5 V20.5 M3 20.5 H21 M8.5 8 H11.5 M8.5 12 H11.5 M8.5 16 H11.5',
        'Data Karyawan' => 'M13 8 A3.5 3.5 0 1 1 6 8 A3.5 3.5 0 1 1 13 8 Z M3 20 C3 16.4 5.8 14.6 9.5 14.6 C13.2 14.6 16 16.4 16 20 M16 4.9 A3.4 3.4 0 0 1 16 11.1 M18 15 C20 15.8 21 17.4 21 20',
        'Absensi' => 'M4 6 H20 V20 H4 Z M4 10.5 H20 M8 3.5 V7.5 M16 3.5 V7.5 M8.8 15 L11 17.2 L15.4 12.9',
        'Hitung Gaji' => 'M5.5 3.5 H18.5 V20.5 H5.5 Z M8.5 7.5 H15.5 M8.5 12 H9 M12 12 H12.5 M15 12 H15.5 M8.5 16 H9 M12 16 H12.5 M15 16 H15.5',
        'Transfer Bank' => 'M3.5 9.5 L12 4 L20.5 9.5 Z M6 9.5 V17 M10 9.5 V17 M14 9.5 V17 M18 9.5 V17 M3.5 20 H20.5',
        'Slip Gaji' => 'M6 3.5 H18 V20.5 L16 19 L14 20.5 L12 19 L10 20.5 L8 19 L6 20.5 Z M9 8 H15 M9 12 H15',
        'Laporan' => 'M4 20.5 H20 M6.5 20 V12 M12 20 V5 M17.5 20 V9',
        'THR' => 'M4 11 H20 V20.5 H4 Z M3 7.5 H21 V11 H3 Z M12 7.5 V20.5 M12 7.5 C9 7.5 7.5 6.3 7.5 5 C7.5 3 11 2.8 12 7.5 C13 2.8 16.5 3 16.5 5 C16.5 6.3 15 7.5 12 7.5',
        'Kompensasi' => 'M20.5 12 A8.5 8.5 0 1 1 3.5 12 A8.5 8.5 0 1 1 20.5 12 Z M12 7 V12.3 L15.5 14.3',
        'Pengaturan' => 'M4 7 H11 M16 7 H20 M4 17 H8 M13 17 H20 M16 7 A2.5 2.5 0 1 1 11 7 A2.5 2.5 0 1 1 16 7 Z M13 17 A2.5 2.5 0 1 1 8 17 A2.5 2.5 0 1 1 13 17 Z',
        'Keluar' => 'M10 4 H4.5 V20 H10 M9.5 12 H20.5 M16.5 8 L20.5 12 L16.5 16',
        'menu' => 'M4 6 H20 M4 12 H13 M4 18 H20',
        'cari' => 'M17.5 11 A6.5 6.5 0 1 1 4.5 11 A6.5 6.5 0 1 1 17.5 11 Z M15.8 15.8 L20 20',
        'bulan' => 'M7.5 8 A8 8 0 0 0 20.9 13.9 A9.2 9.2 0 1 1 9.6 2.6 A8 8 0 0 0 7.5 8 Z',
        'matahari' => 'M16 12 A4 4 0 1 1 8 12 A4 4 0 1 1 16 12 Z M12 2 V4 M12 20 V22 M4.2 4.2 L5.6 5.6 M18.4 18.4 L19.8 19.8 M2 12 H4 M20 12 H22 M4.2 19.8 L5.6 18.4 M18.4 5.6 L19.8 4.2',
        'bawah' => 'M6 9 L12 15 L18 9',
        'kanan' => 'M9 6 L15 12 L9 18',
        'centang' => 'M5 12.5 L10 17.5 L19 7.5',
        'silang' => 'M18 6 L6 18 M6 6 L18 18',
        'titik' => 'M6 12 H6.01 M12 12 H12.01 M18 12 H18.01',
    ][$nama];
@endphp
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ $nama === 'titik' ? 3 : 1.5 }}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" {{ $attributes->class(['shrink-0', 'size-6' => ! $attributes->has('class')]) }}><path d="{{ $d }}"/></svg>
