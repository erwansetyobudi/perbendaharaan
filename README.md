#PLUGIN PERBENDAHARAAN PERPUSTAKAAN UNTUK SLiMS
By Erwan Setyo Budi
================================================

#Fungsi:
1. Mencatat transaksi Pemasukan, Pengeluaran, Hutang, dan Piutang.
2. Menyimpan tanggal, waktu, nominal, bukti transaksi, deskripsi, dan catatan.
3. Menampilkan laporan ringkas dan data grid transaksi.
4. Menyediakan filter tanggal awal, tanggal akhir, dan jenis transaksi.

#Menu admin:
- Sirkulasi > Input Transaksi
- Reporting > Laporan Perbendaharaan

#Perhitungan:
- Saldo = Pemasukan - Pengeluaran.
- Hutang dan Piutang ditampilkan terpisah dan tidak dimasukkan ke saldo.

#Dokumen bukti:
- Format: PDF, JPG, JPEG, PNG.
- Maksimum: 10 MB.
- Folder penyimpanan: files/perbendaharaan/

#Instalasi:
1. Ekstrak folder perbendaharaan ke folder plugins/ pada SLiMS.
2. Pastikan web server dapat menulis ke folder files/.
3. Aktifkan plugin melalui System > Plugins.
4. Buka modul Reporting.

#Hak akses:
Plugin mengikuti hak baca/tulis pada modul Reporting.

#Pembaruan versi 1.0.1:
- Memperbaiki error "Unrecognized element type!" pada field Waktu Transaksi.
- Nominal otomatis diformat menjadi Rp. 100.000 saat diketik.
- Menampilkan terbilang otomatis, misalnya Seratus Ribu Rupiah.
- Format rupiah pada laporan dan data grid diseragamkan menjadi "Rp. ".
