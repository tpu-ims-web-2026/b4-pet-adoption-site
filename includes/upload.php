<?php
// =====================================================================
// PetPal - includes/upload.php                     (Sahibi: Member 1)
// Hayvan fotoğrafı yükleme ve silme yardımcıları.
//
// Kullanan dosyalar: admin/pet_form.php (kaydetme), admin/pet_delete.php (silme)
//
// Kullanım (admin/pet_form.php içinde):
//   require '../includes/upload.php';
//   $upload = save_upload($_FILES['image'] ?? []);
//   if ($upload['error'] !== null) {
//       $errors['image'] = $upload['error'];      // alanın altında gösterilir
//   } elseif ($upload['file'] !== null) {
//       $image = $upload['file'];                 // veritabanına SADECE dosya adı yazılır
//   }                                             // ikisi de null ise fotoğraf seçilmemiştir
//
// Kurallar yönergedeki gibi: hata kodu, en fazla 1 MB, finfo ile gerçek
// dosya türü, uzantı listesi, rastgele dosya adı.
// js/pets.js aynı kuralları tarayıcıda da uygular; asıl kontrol burasıdır.
// =====================================================================

// ---------------------------------------------------------------------
// Ayarlar: kurallar tek yerde, iki kez yazılmaz
// ---------------------------------------------------------------------
const UPLOAD_MAX_BYTES = 1024 * 1024;                 // en büyük dosya: 1 MB = 1.048.576 bayt

const UPLOAD_ALLOWED_TYPES = [                        // izin verilen gerçek tür => kaydedilecek uzantı
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];

const UPLOAD_ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp']; // kullanıcının dosya adındaki uzantı bunlardan biri olmalı

const UPLOAD_PET_DIR = __DIR__ . '/../uploads/pets/'; // fotoğrafların klasörü (includes/ klasörüne göre bir üst klasörde)


// ---------------------------------------------------------------------
// save_upload(): yüklenen fotoğrafı kontrol eder ve uploads/pets/ içine kaydeder.
//
// $file : $_FILES['image'] dizisi
// Dönen değer her zaman iki anahtarlı bir dizidir:
//   ['file' => 'a3f9c1....jpg', 'error' => null]  -> başarılı
//   ['file' => null, 'error' => 'mesaj']          -> hatalı, mesajı göster
//   ['file' => null, 'error' => null]             -> dosya seçilmemiş (fotoğraf zorunlu değil)
// ---------------------------------------------------------------------
function save_upload(array $file): array
{
    // 1. Hata kodu ------------------------------------------------------
    if (!isset($file['error']) || !is_int($file['error'])) {  // alan yok ya da name="image[]" gibi dizi gönderilmiş
        return ['file' => null, 'error' => null];             // dosya seçilmemiş gibi davran
    }

    if ($file['error'] === UPLOAD_ERR_NO_FILE) {              // kullanıcı fotoğraf seçmemiş
        return ['file' => null, 'error' => null];             // hata değil: düzenlemede eski fotoğraf kalır
    }

    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) { // sunucu sınırını aştı
        return ['file' => null, 'error' => 'The image must not be larger than 1 MB.'];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {                   // yarım yükleme, geçici klasör yok gibi diğer hatalar
        return ['file' => null, 'error' => 'The image could not be uploaded. Please try again.'];
    }

    if (!is_uploaded_file($file['tmp_name'])) {               // dosya gerçekten bu formla mı yüklendi? (sahte yol gönderilemesin)
        return ['file' => null, 'error' => 'The image could not be uploaded. Please try again.'];
    }

    // 2. Boyut ----------------------------------------------------------
    $size = filesize($file['tmp_name']);                      // tarayıcının söylediği değil, diskteki gerçek boyut
    if ($size === false || $size === 0) {                     // okunamadı ya da boş dosya
        return ['file' => null, 'error' => 'The image file is empty.'];
    }
    if ($size > UPLOAD_MAX_BYTES) {                           // 1 MB'tan büyük
        return ['file' => null, 'error' => 'The image must not be larger than 1 MB.'];
    }

    // 3. Uzantı listesi -------------------------------------------------
    $extension = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION)); // kullanıcının dosya adındaki uzantı, küçük harfle
    if (!in_array($extension, UPLOAD_ALLOWED_EXTENSIONS, true)) {                 // jpg, jpeg, png, webp değilse
        return ['file' => null, 'error' => 'Please choose a JPG, PNG or WEBP image.'];
    }

    // 4. Gerçek dosya türü (finfo) --------------------------------------
    // Uzantı kolayca değiştirilebilir (virus.php -> virus.jpg). finfo dosyanın
    // ilk baytlarına bakar ve içeriğin gerçekten resim olup olmadığını söyler.
    $finfo = finfo_open(FILEINFO_MIME_TYPE);                  // "image/jpeg" gibi sadece tür adını döndüren finfo
    if ($finfo === false) {                                   // fileinfo eklentisi çalışmıyorsa
        return ['file' => null, 'error' => 'The image could not be checked. Please try again later.'];
    }
    $mimeType = finfo_file($finfo, $file['tmp_name']);        // dosyanın içeriğine göre gerçek türü

    if ($mimeType === false || !isset(UPLOAD_ALLOWED_TYPES[$mimeType])) { // tür okunamadıysa ya da izin verilen üç türden biri değilse
        return ['file' => null, 'error' => 'Please choose a JPG, PNG or WEBP image.'];
    }

    // 5. Rastgele dosya adıyla kaydet -----------------------------------
    if (!is_dir(UPLOAD_PET_DIR) && !mkdir(UPLOAD_PET_DIR, 0755, true)) { //klasör yoksa oluştur (yedek önlem; klasör normalde .gitkeep ile repoda var) 
        return ['file' => null, 'error' => 'The image could not be saved. Please try again later.'];
    }

    $newName = bin2hex(random_bytes(16)) . '.' . UPLOAD_ALLOWED_TYPES[$mimeType]; // örn. 9f2c...e1.jpg: tahmin edilemez, çakışmaz
                                                                                 // uzantı kullanıcıdan değil gerçek türden gelir: .php asla kaydedilemez

    if (!move_uploaded_file($file['tmp_name'], UPLOAD_PET_DIR . $newName)) { // geçici dosyayı uploads/pets/ içine taşı
        return ['file' => null, 'error' => 'The image could not be saved. Please try again later.'];
    }

    return ['file' => $newName, 'error' => null];             // başarılı: veritabanına bu dosya adı yazılır
}


// ---------------------------------------------------------------------
// delete_upload(): uploads/pets/ içindeki bir fotoğrafı siler.
// Kullanım: hayvan silinince (admin/pet_delete.php) ve fotoğraf
// değiştirilince eski dosyayı silmek için (admin/pet_form.php).
//
// $fileName : veritabanındaki pets.image değeri (NULL olabilir)
// Dönen değer: dosya silindiyse true, yoksa veya silinemediyse false
// ---------------------------------------------------------------------
function delete_upload(?string $fileName): bool
{
    if ($fileName === null || $fileName === '') {             // hayvanın fotoğrafı yoksa
        return false;                                         // silinecek bir şey yok
    }

    $path = UPLOAD_PET_DIR . basename($fileName);             // basename: "../config.php" gibi yolları engeller, sadece dosya adı kalır

    if (!is_file($path)) {                                    // dosya zaten yoksa
        return false;
    }

    return unlink($path);                                     // dosyayı sil
}
