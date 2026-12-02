# QRoll Call — Sistem Pencatatan Cepat Presensi Perkuliahan

**QRoll Call** adalah aplikasi presensi perkuliahan berbasis web yang cepat, aman, dan ramah perangkat seluler. Aplikasi ini menggunakan **kode QR dinamis** yang diperbarui otomatis setiap 2 menit untuk mencegah kecurangan titip absen, serta dilengkapi perekaman tanda tangan digital mahasiswa dan ekspor laporan siap cetak.

---

## ✨ Fitur Utama

### 👨‍🏫 Untuk Dosen
* **Kode QR Dinamis Anti-Titip Absen:** Tautan dan gambar QR otomatis diperbarui setiap 2 menit (`QR_REFRESH_SECONDS`) serta langsung hangus saat modal ditutup atau dibuka ulang.
* **Tampilan Proyektor Jarak Jauh:** Modal QR 2-kolom dengan ukuran QR ≥ 750px agar mudah dipindai dari kursi paling belakang di ruang kelas.
* **Dukungan *Team-Teaching* & Multi-Semester:** Beberapa dosen yang mengampu mata kuliah, kelas, dan semester yang sama otomatis terhubung ke satu daftar hadir bersama yang berkelanjutan.
* **Deteksi Pertemuan Otomatis:** Dropdown pertemuan otomatis memilih 1 minggu setelah pertemuan terakhir yang tercatat, disertai peringatan konfirmasi jika memilih pertemuan yang sudah terisi.
* **Ekspor Laporan Lengkap:**
  * **Excel (`.xls`):** Rekapitulasi kehadiran 16 pertemuan, persentase kehadiran, dan log materi perkuliahan.
  * **PDF Bertanda Tangan:** Daftar hadir resmi siap cetak lengkap dengan tanda tangan digital mahasiswa.
* **Mode Terang & Mode Malam (*Dark Mode*):** Antarmuka adaptif untuk kenyamanan penggunaan di berbagai kondisi pencahayaan kelas.

### 🎓 Untuk Mahasiswa
* **Registrasi Satu Kali per Perangkat:** Mahasiswa cukup mengisi NIM, nama lengkap, dan tanda tangan digital pada pertemuan pertama; sesi berikutnya cukup 1 klik konfirmasi kehadiran.
* **Pengikatan Perangkat (*Device Binding*):** Mencegah satu perangkat digunakan untuk mengabsenkan lebih dari satu mahasiswa pada sesi yang sama.

---

## 🛠️ Teknologi yang Digunakan

* **Backend:** PHP 8.x (PDO)
* **Database:** MySQL / MariaDB
* **Frontend:** HTML5, CSS3 (Custom Properties), Vanilla JavaScript
* **Library Eksternal:** [QRCode.js](https://github.com/davidshimjs/qrcodejs) (CDN)

---

## 📁 Struktur Proyek

```text
qroll-call/
├── assets/
│   └── JTIK-white.png               # Logo institusi pada navbar
├── db.php                           # Koneksi database, helper token QR & deteksi IP LAN
├── theme.php                        # Manajemen tema (Light/Dark mode) & komponen UI global
├── index.php                        # Halaman login dosen
├── register.php                     # Registrasi akun dosen baru
├── change_password.php              # Ubah kata sandi dosen
├── logout.php                       # Keluar dari sesi dosen
├── dashboard.php                    # Dasbor utama dosen (kelola kelas, sesi & QR)
├── attend.php                       # Halaman pemindaian & konfirmasi presensi mahasiswa
├── export.php                       # Ekspor rekap kehadiran ke Excel (.xls)
├── export_pdf.php                   # Pratinjau cetak & ekspor PDF bertanda tangan
└── reset_and_update_schema.sql      # Skrip DDL & inisialisasi tabel database
