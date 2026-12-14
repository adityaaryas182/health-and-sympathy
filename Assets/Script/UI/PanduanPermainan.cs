using UnityEngine;
using UnityEngine.UI;

/// <summary>
/// Panel "HOW TO PLAY" di dalam level: beberapa halaman petunjuk dengan tombol Prev/Next.
/// - Game di-pause (Time.timeScale = 0) selama panel terbuka, lalu dikembalikan saat ditutup.
/// - Muncul otomatis satu kali per siswa (disimpan di PlayerPrefs), setelah itu
///   bisa dibuka lagi lewat tombol "i" di level.
/// Objek panel ini dibiarkan AKTIF di scene; Awake menyembunyikannya bila siswa sudah pernah melihat.
/// </summary>
public class PanduanPermainan : MonoBehaviour
{
    [Header("Halaman")]
    [SerializeField] private GameObject[] halaman;
    [SerializeField] private Image[] titik;
    [SerializeField] private Color warnaTitikAktif = new Color32(232, 72, 77, 255);
    [SerializeField] private Color warnaTitikLain = new Color32(44, 62, 80, 70);

    [Header("Tombol")]
    [SerializeField] private Button tombolPrev;
    [SerializeField] private Button tombolNext;
    [SerializeField] private Button tombolMain;

    [Header("Tampil otomatis")]
    [SerializeField] private bool tampilOtomatisSekali = true;

    private const string KunciDilihat = "PANDUAN_LEVEL_DILIHAT_";

    private int indeks;
    private float timeScaleSebelum = 1f;

    private static string Kunci()
    {
        return KunciDilihat + PlayerPrefs.GetInt("id_siswa", 0);
    }

    private void Awake()
    {
        if (!tampilOtomatisSekali || PlayerPrefs.GetInt(Kunci(), 0) == 1)
        {
            gameObject.SetActive(false);
        }
    }

    private void OnEnable()
    {
        timeScaleSebelum = Time.timeScale;
        Time.timeScale = 0f;

        // Lepas tombol jalan yang mungkin sedang ditahan.
        MobileController kontrol = FindFirstObjectByType<MobileController>();
        if (kontrol != null) kontrol.ResetGerakan();

        Tampilkan(0);
    }

    private void OnDisable()
    {
        Time.timeScale = timeScaleSebelum;
        PlayerPrefs.SetInt(Kunci(), 1);
        PlayerPrefs.Save();
    }

    public void Buka()
    {
        gameObject.SetActive(true);
    }

    public void Tutup()
    {
        gameObject.SetActive(false);
    }

    public void Berikutnya()
    {
        Tampilkan(indeks + 1);
    }

    public void Sebelumnya()
    {
        Tampilkan(indeks - 1);
    }

    private void Tampilkan(int i)
    {
        if (halaman == null || halaman.Length == 0) return;

        indeks = Mathf.Clamp(i, 0, halaman.Length - 1);
        for (int h = 0; h < halaman.Length; h++)
        {
            if (halaman[h] != null) halaman[h].SetActive(h == indeks);
        }

        if (titik != null)
        {
            for (int t = 0; t < titik.Length; t++)
            {
                if (titik[t] != null) titik[t].color = t == indeks ? warnaTitikAktif : warnaTitikLain;
            }
        }

        bool terakhir = indeks == halaman.Length - 1;
        if (tombolPrev != null) tombolPrev.gameObject.SetActive(indeks > 0);
        if (tombolNext != null) tombolNext.gameObject.SetActive(!terakhir);
        if (tombolMain != null) tombolMain.gameObject.SetActive(terakhir);
    }
}
