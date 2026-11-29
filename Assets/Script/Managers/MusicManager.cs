using UnityEngine;
using UnityEngine.SceneManagement;

public class MusicManager : MonoBehaviour
{
    public static MusicManager instance;

    public AudioClip menuMusic;   // untuk semua scene menu
    public AudioClip gameMusic;   // untuk Level 01, 02, 03

    // daftar scene yang pakai musik game
    public string[] gameScenes = { "Level 01", "Level 02", "Level 03" };

    private AudioSource audioSource;

    // true = siswa mematikan musik lewat tombol musik. Berlaku di semua scene
    // sampai musik dinyalakan lagi (tidak tersimpan setelah aplikasi ditutup).
    public static bool Dimatikan;

    void Awake()
    {
        // pastikan cuma ada satu MusicManager
        if (instance != null)
        {
            Destroy(gameObject);
            return;
        }
        instance = this;
        DontDestroyOnLoad(gameObject);

        audioSource = GetComponent<AudioSource>();
        audioSource.loop = true;

        SceneManager.sceneLoaded += OnSceneLoaded;
    }

    void Start()
    {
        // putar musik untuk scene pertama saat game dimulai
        PlayMusicFor(SceneManager.GetActiveScene().name);
    }

    void OnSceneLoaded(Scene scene, LoadSceneMode mode)
    {
        PlayMusicFor(scene.name);
    }

    void PlayMusicFor(string sceneName)
    {
        AudioClip targetClip = IsGameScene(sceneName) ? gameMusic : menuMusic;

        bool gantiLagu = audioSource.clip != targetClip;
        if (gantiLagu)
        {
            audioSource.Stop();
            audioSource.clip = targetClip;
        }

        // Musik dimatikan siswa: jangan dinyalakan lagi saat pindah scene.
        if (Dimatikan)
            return;

        // kalau lagu yang benar sudah diputar, jangan restart
        if (!gantiLagu && audioSource.isPlaying)
            return;

        audioSource.Play();
    }

    bool IsGameScene(string sceneName)
    {
        foreach (string s in gameScenes)
        {
            if (s == sceneName) return true;
        }
        return false;
    }

    void OnDestroy()
    {
        SceneManager.sceneLoaded -= OnSceneLoaded;
    }
}