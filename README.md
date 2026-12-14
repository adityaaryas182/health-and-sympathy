# Health and Sympathy

Game edukasi Bahasa Inggris kelas 5 MI Islamadina (tema *Health and Sympathy*) berbasis
**Bayesian Knowledge Tracing (BKT)**. Dibuat dengan Unity 6 (6000.2.13f1) untuk Android,
dengan backend PHP + MySQL untuk penyimpanan jawaban, perhitungan BKT, dan dashboard guru.

## Struktur

| Folder | Isi |
|---|---|
| `Assets/` | Proyek Unity: scene `Level 01`–`Level 03`, script di `Assets/Script/` |
| `Assets/Script/Quiz/QuizManager.cs` | Alur kuis per trap, layar pembahasan, aturan berhenti |
| `Assets/Script/Core/ApiConfig.cs` | Alamat server backend yang dipakai game (satu-satunya tempat) |
| `backend/api/` | API untuk game: `login_siswa`, `get_soal`, `submit_jawaban`, `submit_trap`, `submit_nilai`, `progres_siswa` |
| `backend/config/bkt.php` | Parameter BKT dan semua aturan trap (satu sumber kebenaran) |
| `backend/guru/` | Dashboard guru: rekap penguasaan, nilai, detail siswa, pretest/posttest, kelola soal & siswa |
| `Database/schema.sql` | Struktur tabel (tanpa data) |
| `Database/bank_soal/seed_bank_soal.sql` | Isi awal 6 skill dan 72 soal |

## Desain BKT

- 3 level x 5 trap. Level 1 *Ask and Give Information about One's Health*,
  Level 2 *Expressing Sympathy*, Level 3 *Simple Present Tense* (urutan sesuai saran guru).
- Trap 1–2 = skill pertama (dasar, lanjut), trap 3–4 = skill kedua, trap 5 = remedial.
- Parameter: P(L0) = 0,2, P(T) = 0,1, P(G) = 0,25, P(S) = 0,1.
- Satu trap 3–5 soal. **Menguasai** = P(L) >= 0,95 dan nilai trap >= 80;
  **Cukup** = P(L) >= 0,50 dan nilai >= 60 (nyawa tetap); selain itu **Belum** (nyawa -1).

## Server

Backend sudah di-hosting, dan game langsung memakai server ini:

| | Alamat |
|---|---|
| API game | `https://healthandsympathy.my.id/backend/api/` |
| Dashboard guru | `https://healthandsympathy.my.id/backend/guru/login.php` |

Alamat API diatur di satu tempat, `Assets/Script/Core/ApiConfig.cs` (konstanta `BaseUrl`).
Semua script (login, soal, jawaban, trap, nilai, progres) mengambil alamat dari sana.
Karena itu, siapa pun yang meng-clone proyek ini lalu menekan **Play** atau membuat build
akan terhubung ke server hosting. Data siswa dan nilainya pun tersimpan di database hosting.

## Clone dan menjalankan game

Folder `Library/`, `Temp/`, `Logs/`, `UserSettings/` dan file `.csproj`/`.sln`
sengaja tidak ada di repo; Unity membuatnya ulang otomatis saat proyek dibuka.

Yang perlu disiapkan hanya **Unity 6000.2.13f1** (lewat Unity Hub) dan koneksi internet.
Repo ini privat, jadi akun GitHub Anda harus sudah diundang sebagai collaborator.

1. **Ambil proyek**, pilih salah satu:
   - Dengan Git (akan diminta login GitHub):
     ```
     git clone https://github.com/adityaaryas182/health-and-sympathy.git
     ```
   - Tanpa Git: di halaman repo klik tombol hijau **Code** > **Download ZIP**, lalu ekstrak.
2. **Buka di Unity**: Unity Hub > **Add** > pilih folder hasil clone, buka dengan Unity **6000.2.13f1**.
   Pembukaan pertama memakan waktu sekitar 5–15 menit karena `Library/` dibuat ulang.
3. **Jalankan**: buka scene `Assets/Scenes/Login`, tekan **Play**, lalu login dengan username
   dan NIS siswa. Akun siswa dibuat oleh guru di menu **Siswa** pada dashboard guru (hosting).
4. **Build APK**: **File > Build Profiles** > Android > **Build**. APK yang dihasilkan juga
   langsung memakai server hosting.

### Memperbarui ke versi terbaru

```
git pull
```
Jika ada perubahan di folder `backend/`, unggah ulang folder itu ke hosting.

## Menjalankan backend sendiri di komputer lokal (opsional)

Hanya diperlukan untuk mengembangkan atau menguji backend tanpa menyentuh data di hosting.
Siapkan **Laragon** (Apache, MySQL, PHP).

1. **Backend**: salin folder `backend/` ke `C:\laragon\www\backend`, lalu klik **Start All**
   di Laragon. Cek: `http://localhost/backend/guru/login.php` harus bisa dibuka.
2. **Database**: klik tombol **Database** di Laragon (membuka HeidiSQL), buat database
   `Health_and_Sympathy` (utf8mb4), lalu impor berurutan (File > Run SQL file):
   1. `Database/schema.sql` (struktur tabel)
   2. `Database/bank_soal/seed_bank_soal.sql` (6 skill + 72 soal)
3. **Akun guru**: klik **Terminal** di Laragon, lalu:
   ```
   cd C:\laragon\www\backend
   php create_guru.php admin PasswordAnda "Nama Guru"
   ```
   Login di `http://localhost/backend/guru/login.php` dan tambahkan data siswa di menu **Siswa**.
4. **Arahkan game ke server lokal**: ubah `BaseUrl` di `Assets/Script/Core/ApiConfig.cs` menjadi
   `http://localhost/backend/api/`. Alamat ini hanya bisa dipakai dari Unity Editor di laptop yang
   sama, bukan dari HP. **Kembalikan ke alamat hosting sebelum commit atau build.**

## Memasang backend di hosting

Unggah folder `backend/` ke hosting, buat database, lalu impor `Database/schema.sql` dan
`Database/bank_soal/seed_bank_soal.sql`. Kredensial database hosting diisi di
`backend/config/database.local.php`, file yang tidak ikut ke git. Keterangan lengkapnya ada di
`backend/config/database.php`.
