using System;
using System.Collections;
using System.Collections.Generic;
using TMPro;
using UnityEngine;
using UnityEngine.Networking;
using UnityEngine.UI;

/// <summary>
/// Panel "MY PROGRESS" di MainMenu: menampilkan status dan pemahaman (P-Know BKT) siswa
/// per skill. Data diambil dari api/progres_siswa.php setiap kali panel dibuka.
/// Slot diisi berurutan sesuai urutan skill dari server (level 1 dulu, S1..S6).
/// </summary>
public class ProgresBKTPanel : MonoBehaviour
{
    [Serializable]
    public class KolomLevel
    {
        public int level;
        public TMP_Text materiText;
    }

    [Serializable]
    public class SlotSkill
    {
        public GameObject root;
        public TMP_Text namaText;
        public Image badge;
        public TMP_Text statusText;
        public TMP_Text persenText;
        public Image barFill;
    }

    [Serializable]
    private class SkillData
    {
        public int id_skill;
        public string kode;
        public string nama_skill;
        public string materi;
        public int level_game;
        public bool dimainkan;
        public float pemahaman;
        public int jumlah_jawab;
        public int jumlah_benar;
        public float nilai;
        public string status;
    }

    [Serializable]
    private class ProgresData
    {
        public string nama_siswa;
        public SkillData[] skills;
    }

    [Serializable]
    private class ProgresResponse
    {
        public bool success;
        public string message;
        public ProgresData data;
    }

    [Header("Server")]
    [SerializeField] private string progresUrl = "http://localhost/backend/api/progres_siswa.php";

    [Header("Tampilan")]
    [SerializeField] private KolomLevel[] kolom;
    [SerializeField] private SlotSkill[] slot;
    [SerializeField] private GameObject pesanBox;
    [SerializeField] private TMP_Text pesanText;

    [Header("Warna status")]
    [SerializeField] private Color warnaMenguasai = new Color32(39, 174, 96, 255);
    [SerializeField] private Color warnaCukup = new Color32(242, 153, 0, 255);
    [SerializeField] private Color warnaBelum = new Color32(232, 72, 77, 255);
    [SerializeField] private Color warnaBelumMain = new Color32(149, 165, 166, 255);

    private Coroutine muat;

    private void OnEnable()
    {
        KosongkanSemua();
        if (muat != null) StopCoroutine(muat);
        muat = StartCoroutine(Muat());
    }

    public void Tutup()
    {
        gameObject.SetActive(false);
    }

    private IEnumerator Muat()
    {
        int idSiswa = PlayerPrefs.GetInt("id_siswa", 0);
        if (idSiswa <= 0)
        {
            Pesan("Kamu belum login.\nSilakan login dulu untuk melihat progres.");
            yield break;
        }

        Pesan("Memuat progres...");

        string url = progresUrl + (progresUrl.Contains("?") ? "&" : "?") + "id_siswa=" + idSiswa;
        using UnityWebRequest req = UnityWebRequest.Get(url);
        req.timeout = 15;
        yield return req.SendWebRequest();

        if (req.result != UnityWebRequest.Result.Success)
        {
            Debug.LogWarning("Progres gagal dimuat: " + req.error);
            Pesan("Tidak dapat terhubung ke server.\nTutup lalu buka lagi untuk mencoba ulang.");
            yield break;
        }

        ProgresResponse res = null;
        try
        {
            res = JsonUtility.FromJson<ProgresResponse>(req.downloadHandler.text);
        }
        catch (Exception e)
        {
            Debug.LogWarning("Respons progres tidak valid: " + e.Message + "\n" + req.downloadHandler.text);
        }

        if (res == null || !res.success || res.data == null || res.data.skills == null)
        {
            Pesan(res != null && !string.IsNullOrEmpty(res.message) ? res.message : "Data progres tidak dapat dibaca.");
            yield break;
        }

        Tampilkan(res.data);
        if (pesanBox != null) pesanBox.SetActive(false);
        muat = null;
    }

    private void Tampilkan(ProgresData data)
    {
        foreach (KolomLevel k in kolom)
        {
            SkillData s = Array.Find(data.skills, x => x.level_game == k.level);
            if (k.materiText != null) k.materiText.text = s != null ? s.materi : "";
        }

        for (int i = 0; i < slot.Length; i++)
        {
            SlotSkill v = slot[i];
            if (i >= data.skills.Length)
            {
                if (v.root != null) v.root.SetActive(false);
                continue;
            }

            SkillData s = data.skills[i];
            if (v.root != null) v.root.SetActive(true);
            v.namaText.text = s.nama_skill;

            if (!s.dimainkan)
            {
                IsiBelumMain(v);
                continue;
            }

            Color warna = WarnaStatus(s.status);
            v.badge.color = warna;
            v.statusText.text = s.status;
            v.persenText.text = Persen(s.pemahaman);
            v.barFill.color = warna;
            AturBar(v.barFill, s.pemahaman);
        }
    }

    private void IsiBelumMain(SlotSkill v)
    {
        v.badge.color = warnaBelumMain;
        v.statusText.text = "Belum Dimainkan";
        v.persenText.text = "-";
        AturBar(v.barFill, 0f);
    }

    // Bar memakai lebar (anchor) agar sudut sprite 9-slice tetap bulat.
    private static void AturBar(Image bar, float p)
    {
        p = Mathf.Clamp01(p);
        var rt = (RectTransform)bar.transform;
        rt.anchorMin = new Vector2(0f, 0f);
        rt.anchorMax = new Vector2(p, 1f);
        rt.offsetMin = Vector2.zero;
        rt.offsetMax = Vector2.zero;
        bar.enabled = p > 0.001f;
    }

    private void KosongkanSemua()
    {
        foreach (KolomLevel k in kolom)
        {
            if (k.materiText != null) k.materiText.text = "";
        }
        foreach (SlotSkill v in slot)
        {
            if (v.root != null) v.root.SetActive(true);
            v.namaText.text = "";
            IsiBelumMain(v);
            v.statusText.text = "";
        }
    }

    private void Pesan(string isi)
    {
        if (pesanBox != null) pesanBox.SetActive(true);
        if (pesanText != null) pesanText.text = isi;
    }

    private Color WarnaStatus(string status)
    {
        switch (status)
        {
            case "Menguasai": return warnaMenguasai;
            case "Cukup Menguasai": return warnaCukup;
            case "Belum Menguasai": return warnaBelum;
            default: return warnaBelumMain;
        }
    }

    private static string Persen(float p)
    {
        return Mathf.RoundToInt(Mathf.Clamp01(p) * 100f) + "%";
    }
}
