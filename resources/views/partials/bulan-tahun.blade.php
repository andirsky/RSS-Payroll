{{-- Bulan dan tahun, dua isian terpisah --}}
@php $kini = $awal ?? now(); $th = now()->year; @endphp
<div class="grid"><x-isian label="Bulan" name="month" :opsi="App\Models\Payroll::MONTHS" :value="$kini->month" /><x-isian label="Tahun" name="year" :opsi="collect(range($th + 1, $th - 4))->mapWithKeys(fn ($y) => [$y => $y])" :value="$kini->year" /></div>
