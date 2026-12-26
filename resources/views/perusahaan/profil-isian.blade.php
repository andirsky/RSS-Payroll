<div class="grid" style="--k:3">
    <x-isian label="Nama perusahaan" name="name" :value="$c?->name" kelas="l2" required /><x-isian label="Kode" name="code" :value="$c?->code" maxlength="8" required help="Dipakai di nomor penggajian" />
    <x-isian label="NPWP perusahaan" name="npwp" :value="$c?->npwp" /><x-isian label="Kota" name="city" :value="$c?->city" /><x-isian label="Tanggal gajian" name="payday" type="number" min="1" max="31" :value="$c?->payday ?? 28" required />
    <x-isian label="Alamat" name="address" :value="$c?->address" kelas="lp" />
    <x-isian label="Nama penghubung" name="contact" :value="$c?->contact" /><x-isian label="Telepon" name="phone" :value="$c?->phone" /><x-isian label="Email" name="email" type="email" :value="$c?->email" />
    <x-isian label="Kontrak mulai" name="contract_start" type="date" :value="$c?->contract_start" /><x-isian label="Kontrak berakhir" name="contract_end" type="date" :value="$c?->contract_end" />
</div>
