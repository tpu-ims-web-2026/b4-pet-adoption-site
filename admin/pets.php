<?php
// =====================================================================
// PetPal - admin/pets.php (Manage Pets)            (Sahibi: Member 1)
// Tüm hayvanların tablosu: durum rozeti, düzenle ve sil butonları,
// duruma göre filtre (?status=available | adopted | hidden).
//
// Bağlı dosyalar:
//   admin/pet_form.php   -> "Add new pet" ve "Edit" (M1)
//   admin/pet_delete.php -> "Delete" formu buraya POST eder (M1)
//   includes/auth.php    -> require_admin() (M3), get_flash() (M2)
//   js/admin.js          -> data-confirm olan formlarda onay penceresi (M3)
// =====================================================================

require_once '../config.php';                         // veritabanı bağlantısı ($pdo) - Member 2
require_once '../includes/auth.php';                  // oturum, require_admin(), get_flash() - Member 2 ve 3

$base      = '../';                                   // admin/ klasöründeyiz; require_admin() yönlendirirken de bunu kullanır
$pageTitle = 'Manage Pets';                           // sekme başlığı

require_admin();                                      // giriş yoksa login.php'ye, admin değilse ana sayfaya yönlendirir; rol veritabanından doğrulanır

// ---------------------------------------------------------------------
// Silme formları için CSRF token: başka bir siteden gizlice gönderilen
// silme isteklerini engeller. admin/pet_delete.php bu değeri kontrol eder.
// ---------------------------------------------------------------------
if (empty($_SESSION['csrf_token'])) {                 // oturumda henüz token yoksa
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // 64 karakterlik rastgele token üret
}

// ---------------------------------------------------------------------
// Durum filtresi (GET): sadece bilinen değerler kabul edilir
// ---------------------------------------------------------------------
$statusLabels = [                                     // pets.status ENUM değerleri => görünen ad
    'available' => 'Available',
    'adopted'   => 'Adopted',
    'hidden'    => 'Hidden',
];

$statusFilter = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : ''; // ?status= değeri (dizi gönderilirse yok say)
if (!isset($statusLabels[$statusFilter])) {           // listede olmayan bir değerse (örn. ?status=abc)
    $statusFilter = '';                               // filtre yok: tüm hayvanlar
}

// ---------------------------------------------------------------------
// Filtre linklerindeki sayılar: her durumda kaç hayvan var
// ---------------------------------------------------------------------
$stmt = $pdo->prepare('SELECT status, COUNT(*) FROM pets GROUP BY status'); // duruma göre grupla ve say
$stmt->execute();                                     // parametre yok, yine de prepare + execute kuralına uyulur
$statusCounts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR); // sonuç: ['available' => 10, 'adopted' => 1, 'hidden' => 1]
$totalCount   = array_sum($statusCounts);             // tüm hayvanların sayısı ("All" linki için)

// ---------------------------------------------------------------------
// Hayvan listesi (kategori adı JOIN ile). Filtre varsa WHERE eklenir.
// WHERE metni sabittir; durum değeri sadece execute() ile ? yerine verilir.
// ---------------------------------------------------------------------
$params = [];                                         // ? yerlerine gidecek değerler
$where  = '';                                         // filtre yoksa WHERE yok
if ($statusFilter !== '') {                           // bir durum seçildiyse
    $where    = 'WHERE p.status = ?';
    $params[] = $statusFilter;
}

$stmt = $pdo->prepare(                                // tablo sorgusu
    'SELECT p.pet_id, p.name, p.breed, p.gender, p.size, p.city, p.image, p.status, p.created_at,
            c.name AS category_name
       FROM pets p
       JOIN pet_categories c ON c.category_id = p.category_id
     ' . $where . '
      ORDER BY p.created_at DESC'                     // en yeni eklenen en üstte
);
$stmt->execute($params);
$pets = $stmt->fetchAll(PDO::FETCH_ASSOC);            // tüm satırları al

$flash = get_flash();                                 // pet_form.php / pet_delete.php'nin bıraktığı tek seferlik mesaj

require_once '../includes/header.php';                // ortak üst kısım (admin klasöründe admin.css de yüklenir)
?>

<div class="section-header"><!-- başlık solda, ekleme butonu sağda -->
    <h1 class="page-title">Manage Pets</h1><!-- sayfa başlığı -->
    <a href="pet_form.php" class="btn btn-primary">+ Add new pet</a><!-- yeni hayvan formu (aynı form ekleme ve düzenleme yapar) -->
</div>

<?php if ($flash !== null): // "Pet saved." gibi bir mesaj varsa ?>
<div class="<?= $flash['type'] === 'success' ? 'alert-success' : 'alert-error' ?>" role="alert"><!-- yeşil ya da kırmızı kutu (forms.css) -->
    <?= e($flash['message'] ?? '') ?>
</div>
<?php endif; ?>

<nav class="status-filter" aria-label="Filter pets by status"><!-- durum filtresi: link olduğu için JS kapalıyken de çalışır -->
    <a href="pets.php"<?= $statusFilter === '' ? ' class="active" aria-current="page"' : '' ?>>All (<?= (int)$totalCount ?>)</a><!-- filtre yok -->
<?php foreach ($statusLabels as $value => $label): // her durum için bir link ?>
    <a href="pets.php?status=<?= e($value) ?>"<?= $statusFilter === $value ? ' class="active" aria-current="page"' : '' ?>><?= e($label) ?> (<?= (int)($statusCounts[$value] ?? 0) ?>)</a><!-- seçili link vurgulanır -->
<?php endforeach; ?>
</nav>

<?php if (count($pets) === 0): // gösterilecek hayvan yoksa ?>
<p class="empty-state">
    <?= $statusFilter === '' ? 'No pets have been added yet.' : 'There are no ' . e(strtolower($statusLabels[$statusFilter])) . ' pets.' ?><!-- filtreye göre mesaj -->
    <a href="pet_form.php">Add a pet</a>
</p>
<?php else: // hayvan varsa tabloyu göster ?>
<div class="table-wrap"><!-- dar ekranda tablo yatay kayar (stil admin.css, M3) -->
    <table class="admin-table" id="pets-table"><!-- admin.js canlı tablo araması bu tabloyu kullanabilir -->
        <caption class="visually-hidden">All pets with their status</caption><!-- ekran okuyucu için tablo açıklaması -->
        <thead>
            <tr>
                <th scope="col">Photo</th>
                <th scope="col">Name</th>
                <th scope="col">Category</th>
                <th scope="col">Gender / Size</th>
                <th scope="col">City</th>
                <th scope="col">Status</th>
                <th scope="col">Added</th>
                <th scope="col">Actions</th>
            </tr>
        </thead>
        <tbody>
<?php foreach ($pets as $pet): // her hayvan için bir satır ?>
<?php $petImage = $pet['image'] ? '../uploads/pets/' . $pet['image'] : '../images/no-photo.png'; // fotoğraf yoksa varsayılan görsel ?>
            <tr>
                <td><img src="<?= e($petImage) ?>" alt="" width="64" height="48" class="table-thumb" loading="lazy"></td><!-- küçük fotoğraf; isim yanında yazdığı için alt boş -->
                <td>
                    <a href="../pet.php?id=<?= (int)$pet['pet_id'] ?>"><?= e($pet['name']) ?></a><!-- herkese açık detay sayfası (gizli hayvanı admin görebilir) -->
<?php if ($pet['breed'] !== null && $pet['breed'] !== ''): // cinsi biliniyorsa ?>
                    <br><small><?= e($pet['breed']) ?></small><!-- cinsi isim altında küçük yazı -->
<?php endif; ?>
                </td>
                <td><?= e($pet['category_name']) ?></td><!-- tür -->
                <td><?= e(ucfirst($pet['gender'])) ?> / <?= e(ucfirst($pet['size'])) ?></td><!-- cinsiyet / boyut -->
                <td><?= e($pet['city']) ?></td><!-- şehir -->
                <td><span class="badge badge-<?= e($pet['status']) ?>"><?= e($statusLabels[$pet['status']] ?? ucfirst($pet['status'])) ?></span></td><!-- durum rozeti (renkleri forms.css) -->
                <td><time datetime="<?= e(date('Y-m-d', strtotime($pet['created_at']))) ?>"><?= e(date('M j, Y', strtotime($pet['created_at']))) ?></time></td><!-- eklenme tarihi -->
                <td class="table-actions">
                    <a href="pet_form.php?id=<?= (int)$pet['pet_id'] ?>" class="btn btn-secondary">Edit</a><!-- düzenleme formu -->
                    <form action="pet_delete.php" method="post"
                          data-confirm="Delete <?= e($pet['name']) ?>? Its photo and all its applications will be removed. This cannot be undone."><!-- sadece POST ile silinir; admin.js bu metinle onay sorar -->
                        <input type="hidden" name="pet_id" value="<?= (int)$pet['pet_id'] ?>"><!-- silinecek hayvanın id'si -->
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>"><!-- pet_delete.php bu token'ı kontrol eder -->
                        <button type="submit" class="btn btn-secondary btn-danger">Delete</button><!-- sil butonu -->
                    </form>
                </td>
            </tr>
<?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php require_once '../includes/footer.php'; // ortak alt kısım (admin klasöründe admin.js de yüklenir) ?>
