using UnityEngine;
using UnityEngine.UI;

public class MusicToggle : MonoBehaviour
{
    AudioSource musicSource;

    public Image musicIcon;        // opsional
    public Sprite musicOnSprite;   // opsional
    public Sprite musicOffSprite;  // opsional

    void OnEnable()
    {
        CariSumberMusik();
        PerbaruiIkon();
    }

    void CariSumberMusik()
    {
        if (musicSource != null) return;

        GameObject obj = GameObject.FindGameObjectWithTag("BGM");
        if (obj != null)
            musicSource = obj.GetComponent<AudioSource>();
    }

    public void ToggleMusic()
    {
        CariSumberMusik();
        if (musicSource == null) return;

        // Status disimpan di MusicManager agar tetap berlaku saat pindah scene.
        MusicManager.Dimatikan = !MusicManager.Dimatikan;

        if (MusicManager.Dimatikan)
        {
            musicSource.Pause();
        }
        else
        {
            musicSource.UnPause();
            if (!musicSource.isPlaying)
                musicSource.Play();
        }

        PerbaruiIkon();
    }

    void PerbaruiIkon()
    {
        if (musicIcon != null && musicOnSprite != null && musicOffSprite != null)
            musicIcon.sprite = MusicManager.Dimatikan ? musicOffSprite : musicOnSprite;
    }
}