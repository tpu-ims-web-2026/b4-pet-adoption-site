<?php
// =====================================================================
// PetPal - admin/pet_delete.php (Delete Pet)        (Sahibi: Member 1)
// Ekranı yoktur: admin/pets.php'deki "Delete" formu buraya POST eder,
// iş bitince tekrar admin/pets.php'ye yönlendirir (mesaj orada görünür).
//
// Güvenlik:
//   - sadece admin (require_admin), sadece POST (link ile silinemez)
//   - CSRF token kontrolü (başka siteden gizli silme isteği engellenir)
//   - pet_id sadece pozitif tam sayı olabilir; sorgular prepared statement
//
// Silinenler:
//   - pets satırı
//   - o hayvana ait başvurular: adoption_applications.pet_id yabancı
//     anahtarı ON DELETE CASCADE olduğu için veritabanı kendisi siler
//   - fotoğraf dosyası (includes/upload.php -> delete_upload)
// =====================================================================

require_once '../config.php';                         // veritabanı bağlantısı ($pdo) - Member 2
require_once '../includes/auth.php';                  // oturum, require_admin(), set_flash() - Member 2 ve 3
require_once '../includes/upload.php';                // delete_upload() - Member 1

$base = '../';                                        // admin/ klasöründeyiz; require_admin() yönlendirirken de bunu kullanır

require_admin();                                      // giriş yoksa login.php'ye, admin değilse ana sayfaya

// ---------------------------------------------------------------------
// 1) Sadece POST kabul edilir. Adres çubuğundan ya da bir linkten
//    (GET) gelen istek hiçbir şey silmeden listeye döner.
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Pets can only be deleted with the Delete button.');
    redirect('pets.php');
}

// ---------------------------------------------------------------------
// 2) CSRF token: admin/pets.php formdaki gizli alana koyar, burada
//    oturumdaki değerle karşılaştırılır. hash_equals() zamanlama
//    saldırısına karşı güvenli karşılaştırma yapar.
// ---------------------------------------------------------------------
$sessionToken = isset($_SESSION['csrf_token']) && is_string($_SESSION['csrf_token']) ? $_SESSION['csrf_token'] : '';
$postToken    = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : '';

if ($sessionToken === '' || !hash_equals($sessionToken, $postToken)) { // token yok ya da uyuşmuyor
    set_flash('error', 'Your session has expired. Please try deleting again.');
    redirect('pets.php');
}

// ---------------------------------------------------------------------
// 3) Silinecek hayvanın id'si (pozitif tam sayı olmalı)
// ---------------------------------------------------------------------
$petId = filter_input(INPUT_POST, 'pet_id', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],                  // 0, eksi sayı, "abc", "1.5" ve dizi kabul edilmez
]);

if ($petId === null || $petId === false) {            // id gönderilmemiş ya da geçersiz
    set_flash('error', 'Please choose a valid pet to delete.');
    redirect('pets.php');
}

// ---------------------------------------------------------------------
// 4) Silme işlemi (transaction içinde)
//    FOR UPDATE: bu sırada başka bir admin aynı hayvanın başvurusunu
//    onaylıyorsa (admin/application.php) işlemler birbirini bekler.
// ---------------------------------------------------------------------
$pet = null;                                          // silinen hayvanın adı ve fotoğrafı (mesaj ve dosya için)
$applicationCount = 0;                                // onunla birlikte silinen başvuru sayısı

try {
    $pdo->beginTransaction();                         // ya hepsi olur ya hiçbiri

    $stmt = $pdo->prepare('SELECT pet_id, name, image FROM pets WHERE pet_id = ? FOR UPDATE'); // satırı kilitle
    $stmt->execute([$petId]);
    $pet = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($pet !== null) {                              // hayvan hâlâ varsa
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM adoption_applications WHERE pet_id = ?'); // kaç başvuru gidecek?
        $stmt->execute([$petId]);
        $applicationCount = (int)$stmt->fetchColumn();

        $stmt = $pdo->prepare('DELETE FROM pets WHERE pet_id = ?'); // başvurular CASCADE ile otomatik silinir
        $stmt->execute([$petId]);
    }

    $pdo->commit();                                   // değişiklikleri kalıcı yap
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();                             // hata olursa hiçbir şey silinmez
    }
    set_flash('error', 'The pet could not be deleted right now. Please try again later.');
    redirect('pets.php');
}

if ($pet === null) {                                  // hayvan yoktu (örn. başka sekmede zaten silinmiş)
    set_flash('error', 'That pet could not be found. It may have been deleted already.');
    redirect('pets.php');
}

// ---------------------------------------------------------------------
// 5) Fotoğraf dosyasını sil. Veritabanı kaydı silindikten SONRA yapılır:
//    silme başarısız olsaydı fotoğraf kaybolmamalıydı.
//    sample-*.jpg örnek fotoğrafları repoda durur, silinmez.
// ---------------------------------------------------------------------
if (!empty($pet['image']) && !str_starts_with($pet['image'], 'sample-')) {
    delete_upload($pet['image']);                     // basename() ile sadece uploads/pets içindeki dosya silinir
}

// ---------------------------------------------------------------------
// 6) Başarı mesajı ve listeye dönüş
// ---------------------------------------------------------------------
$message = $pet['name'] . ' was deleted.';            // örn. "Luna was deleted."
if ($applicationCount === 1) {
    $message .= ' 1 application was also removed.';
} elseif ($applicationCount > 1) {
    $message .= ' ' . $applicationCount . ' applications were also removed.';
}

set_flash('success', $message);                       // admin/pets.php gösterir (e() ile, XSS güvenli)
redirect('pets.php');
