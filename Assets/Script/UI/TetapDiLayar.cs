using UnityEngine;

/// <summary>
/// Menjaga tombol tetap terlihat di layar.
/// Beberapa tombol (Back, Musik) diletakkan di luar kanvas desain 1920x1080 agar
/// berada di tepi layar HP lebar (20:9). Di layar 16:9 posisi itu jatuh di luar
/// layar, sehingga tombol digeser masuk secukupnya. Di layar lebar posisinya
/// tidak berubah.
/// </summary>
[RequireComponent(typeof(RectTransform))]
public sealed class TetapDiLayar : MonoBehaviour
{
    [Tooltip("Jarak minimal dari tepi area aman (satuan layar, piksel).")]
    [SerializeField] private float jarakTepi = 12f;

    private RectTransform rt;
    private RectTransform batas;
    private Vector2 posisiAsal;
    private readonly Vector3[] sudut = new Vector3[4];
    private readonly Vector3[] sudutBatas = new Vector3[4];

    private void Awake()
    {
        rt = (RectTransform)transform;
        posisiAsal = rt.anchoredPosition;

        SafeAreaController area = GetComponentInParent<SafeAreaController>();
        if (area != null)
        {
            batas = (RectTransform)area.transform;
        }
        else
        {
            Canvas canvas = GetComponentInParent<Canvas>();
            batas = canvas != null ? (RectTransform)canvas.rootCanvas.transform : null;
        }
    }

    private void LateUpdate()
    {
        if (batas == null)
        {
            return;
        }

        rt.anchoredPosition = posisiAsal;
        rt.GetWorldCorners(sudut);
        batas.GetWorldCorners(sudutBatas);

        // Canvas Screen Space - Overlay: satuan dunia = piksel layar.
        float jarak = jarakTepi;

        float geserX = 0f;
        if (sudut[0].x < sudutBatas[0].x + jarak)
        {
            geserX = sudutBatas[0].x + jarak - sudut[0].x;
        }
        else if (sudut[2].x > sudutBatas[2].x - jarak)
        {
            geserX = sudutBatas[2].x - jarak - sudut[2].x;
        }

        if (geserX != 0f)
        {
            rt.position += new Vector3(geserX, 0f, 0f);
        }
    }
}
