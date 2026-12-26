<x-isian label="Nama lengkap sesuai KTP" name="name" :value="$e?->name" kelas="lp" required />
<x-isian label="NIK" name="nik" :value="$e?->nik" inputmode="numeric" maxlength="20" required help="16 digit, dicek otomatis agar tidak dobel" /><x-isian label="Jenis kelamin" name="gender" :opsi="['L' => 'Laki-laki', 'P' => 'Perempuan']" pilih="Pilih" :value="$e?->gender" />
<x-isian label="Tempat lahir" name="birth_place" :value="$e?->birth_place" /><x-isian label="Tanggal lahir" name="birth_date" type="date" :value="$e?->birth_date" />
<x-isian label="Telepon" name="phone" :value="$e?->phone" /><x-isian label="Kota" name="city" :value="$e?->city" />
<x-isian label="Alamat" name="address" :value="$e?->address" kelas="lp" /><x-isian label="Kelurahan" name="village" :value="$e?->village" /><x-isian label="Kecamatan" name="district" :value="$e?->district" />
