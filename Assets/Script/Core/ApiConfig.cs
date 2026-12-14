/// <summary>
/// Alamat server backend. SATU-SATUNYA tempat untuk mengganti server.
///
/// Hosting (dipakai untuk build APK / sidang):
///     https://healthandsympathy.my.id/backend/api/
/// Lokal (Laragon, hanya bisa dari Editor di laptop yang sama):
///     http://localhost/backend/api/
///
/// Semua script (LoginSiswa, QuizManager, FinishLine, ProgresBKTPanel,
/// PengirimData) mengambil URL dari sini, bukan dari Inspector.
/// </summary>
public static class ApiConfig
{
    public const string BaseUrl = "https://healthandsympathy.my.id/backend/api/";

    /// <summary>URL lengkap untuk file API, misal Url("get_soal.php").</summary>
    public static string Url(string namaFile)
    {
        return BaseUrl + namaFile;
    }
}
