<?php
// =====================================================================
// PetPal - admin/pet_form.php (Add / Edit Pet)     (Sahibi: Member 1)
// Tek form iki iş yapar:
//   pet_form.php        -> yeni hayvan ekler (INSERT)
//   pet_form.php?id=7   -> 7 numaralı hayvanı düzenler (UPDATE)
//
// İmza özelliğindeki M1 payı: durum sadece "available" veya "hidden"
// seçilebilir. "adopted" sadece başvuru onayıyla (admin/application.php, M3)
// atanır; sahte gönderilen "adopted" değeri reddedilir, sahiplenilmiş bir
// hayvanın durumu bu formdan değiştirilemez.
//
// Bağlı dosyalar: includes/upload.php (fotoğraf), js/pets.js (önizleme ve
// tarayıcı kontrolleri), admin/pets.php (kayıttan sonra geri dönülen liste)
// =====================================================================

require_once '../config.php';                         // veritabanı bağlantısı ($pdo) - Member 2
require_once '../includes/auth.php';                  // oturum, require_admin(), old(), flash - Member 2 ve 3
require_once '../includes/upload.php';                // save_upload(), delete_upload() - Member 1

$base = '../';                                        // admin/ klasöründeyiz; require_admin() yönlendirirken de bunu kullanır

require_admin();                                      // giriş yoksa login.php'ye, admin değilse ana sayfaya

if (empty($_SESSION['csrf_token'])) {                 // admin/pets.php ile aynı CSRF token
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ---------------------------------------------------------------------
// Sabit seçenekler (pets tablosundaki ENUM değerleri)
// ---------------------------------------------------------------------
$genders = ['male' => 'Male', 'female' => 'Female', 'unknown' => 'Unknown']; // pets.gender
$sizes   = ['small' => 'Small', 'medium' => 'Medium', 'large' => 'Large'];   // pets.size
$editableStatuses = ['available' => 'Available', 'hidden' => 'Hidden'];      // bu formdan seçilebilen durumlar ("adopted" YOK)

$stmt = $pdo->prepare('SELECT category_id, name FROM pet_categories ORDER BY name'); // kategori listesi
$stmt->execute();
$categories = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);   // [1 => 'Dog', 2 => 'Cat', ...]

// ---------------------------------------------------------------------
// Ekleme mi düzenleme mi? (?id= varsa düzenleme)
// ---------------------------------------------------------------------
$petId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],                  // sadece 1 veya daha büyük tam sayı
]);                                                   // ?id yoksa null, geçersizse false
$isEdit = isset($_GET['id']);                         // adreste id yazıyor mu?
$pet    = null;                                       // düzenlenen hayvanın veritabanındaki hâli

if ($isEdit) {
    if ($petId !== false && $petId !== null) {        // id geçerli bir sayıysa veritabanından oku
        $stmt = $pdo->prepare(
            'SELECT pet_id, category_id, name, breed, gender, age_months, size, city,
                    description, vaccinated, image, status
               FROM pets
              WHERE pet_id = ?
              LIMIT 1'
        );
        $stmt->execute([$petId]);
        $pet = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    if ($pet === null) {                              // id geçersiz ya da hayvan yok
        set_flash('error', 'That pet could not be found.');
        redirect('pets.php');                         // listeye dön (admin/pets.php)
    }
}

$isAdopted = ($pet !== null && $pet['status'] === 'adopted'); // sahiplenilmiş hayvanın durumu değiştirilemez

// ---------------------------------------------------------------------
// Formun başlangıç değerleri: yeni hayvanda boş, düzenlemede veritabanından
// ---------------------------------------------------------------------
$form = [
    'name'        => $pet ? (string)$pet['name'] : '',
    'category_id' => $pet ? (string)$pet['category_id'] : '',
    'breed'       => $pet ? (string)($pet['breed'] ?? '') : '',
    'gender'      => $pet ? (string)$pet['gender'] : '',
    'age_months'  => $pet ? (string)$pet['age_months'] : '',
    'size'        => $pet ? (string)$pet['size'] : '',
    'city'        => $pet ? (string)$pet['city'] : '',
    'description' => $pet ? (string)$pet['description'] : '',
    'vaccinated'  => $pet ? (string)(int)$pet['vaccinated'] : '0', // yeni hayvanda "No" seçili başlar
    'status'      => $pet ? (string)$pet['status'] : 'available', // yeni hayvan varsayılan olarak sahiplenilebilir
];

$errors    = [];                                      // alan adı => hata mesajı (alanın altında gösterilir)
$formError = '';                                      // formun tamamıyla ilgili hata (üstte kırmızı kutu)

// =====================================================================
// FORM GÖNDERİLDİ
// =====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $postToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : '';

    if ($_POST === [] && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { // dosya sunucu sınırını aşınca PHP $_POST'u boş bırakır
        $formError = 'The form was too large to send. Please choose a photo smaller than 1 MB.';
    } elseif (!hash_equals($_SESSION['csrf_token'], $postToken)) {     // token yoksa ya da uyuşmuyorsa
        $formError = 'Your session has expired. Please submit the form again.';
    } else {

        // --- Değerleri oku (dizi gönderilirse boş say) ------------------
        foreach (array_keys($form) as $key) {
            if ($key === 'status' && $isAdopted) {    // sahiplenilmiş hayvanda durum formdan okunmaz
                continue;
            }
            $form[$key] = isset($_POST[$key]) && is_scalar($_POST[$key]) ? trim((string)$_POST[$key]) : '';
        }

        // --- Kontroller (js/pets.js aynılarını tarayıcıda da yapar) ----
        $nameLength = mb_strlen($form['name'], 'UTF-8');
        if ($form['name'] === '') {
            $errors['name'] = 'Name is required.';
        } elseif ($nameLength > 60) {                 // pets.name VARCHAR(60)
            $errors['name'] = 'Name must not exceed 60 characters.';
        }

        if (!ctype_digit($form['category_id']) || !isset($categories[(int)$form['category_id']])) { // tabloda olan bir kategori mi?
            $errors['category_id'] = 'Please choose a category.';
        }

        if (mb_strlen($form['breed'], 'UTF-8') > 80) { // pets.breed VARCHAR(80), boş olabilir
            $errors['breed'] = 'Breed must not exceed 80 characters.';
        }

        if (!isset($genders[$form['gender']])) {      // ENUM değerlerinden biri mi?
            $errors['gender'] = 'Please choose a gender.';
        }

        if (!preg_match('/^\d{1,4}$/', $form['age_months']) || (int)$form['age_months'] > 1200) { // sadece rakam, 0-1200 ay
            $errors['age_months'] = 'Age must be a whole number of months between 0 and 1200.';
        }

        if (!isset($sizes[$form['size']])) {
            $errors['size'] = 'Please choose a size.';
        }

        if ($form['city'] === '') {
            $errors['city'] = 'City is required.';
        } elseif (mb_strlen($form['city'], 'UTF-8') > 60) { // pets.city VARCHAR(60)
            $errors['city'] = 'City must not exceed 60 characters.';
        }

        if ($form['description'] === '') {
            $errors['description'] = 'Description is required.';
        } elseif (mb_strlen($form['description'], 'UTF-8') > 2000) {
            $errors['description'] = 'Description must not exceed 2000 characters.';
        }

        if ($form['vaccinated'] !== '0' && $form['vaccinated'] !== '1') { // radyo butonu: Yes = 1, No = 0
            $errors['vaccinated'] = 'Please choose whether the pet is vaccinated.';
        }

        if (!$isAdopted && !isset($editableStatuses[$form['status']])) { // "adopted" elle gönderilse bile burada reddedilir
            $errors['status'] = 'Please choose Available or Hidden.';
        }

        // --- Fotoğraf: sadece diğer alanlar doğruysa kaydedilir ---------
        // (böylece form hatalıyken diske boşuna dosya yazılmaz)
        $newImage = null;
        if (empty($errors)) {
            $upload = save_upload($_FILES['image'] ?? []);
            if ($upload['error'] !== null) {
                $errors['image'] = $upload['error'];
            } else {
                $newImage = $upload['file'];          // fotoğraf seçilmediyse null
            }
        }

        // --- Veritabanına yaz -------------------------------------------
        if (empty($errors)) {
            $oldImage = $pet['image'] ?? null;        // düzenlemede eski fotoğrafın adı
            $image    = $newImage ?? $oldImage;       // yeni fotoğraf yoksa eskisi kalır
            $breed    = $form['breed'] !== '' ? $form['breed'] : null; // boş cins NULL olarak saklanır

            try {
                if ($isEdit) {
                    $stmt = $pdo->prepare(
                        "UPDATE pets
                            SET category_id = ?, name = ?, breed = ?, gender = ?, age_months = ?,
                                size = ?, city = ?, description = ?, vaccinated = ?, image = ?,
                                status = CASE WHEN status = 'adopted' THEN status ELSE ? END
                          WHERE pet_id = ?"
                    );                                // CASE: bu sırada başka admin onay verip hayvanı 'adopted' yaptıysa geri alınmaz
                    $stmt->execute([
                        (int)$form['category_id'], $form['name'], $breed, $form['gender'], (int)$form['age_months'],
                        $form['size'], $form['city'], $form['description'], (int)$form['vaccinated'], $image,
                        $isAdopted ? 'adopted' : $form['status'],
                        $petId,
                    ]);
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO pets
                            (category_id, name, breed, gender, age_months, size, city, description,
                             vaccinated, image, status, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $stmt->execute([
                        (int)$form['category_id'], $form['name'], $breed, $form['gender'], (int)$form['age_months'],
                        $form['size'], $form['city'], $form['description'], (int)$form['vaccinated'], $image,
                        $form['status'],
                        (int)(current_user()['user_id'] ?? 0), // hayvanı ekleyen admin
                    ]);
                }
            } catch (PDOException $exception) {
                delete_upload($newImage);             // kayıt olmadıysa yeni yüklenen fotoğrafı da sil
                $formError = 'The pet could not be saved right now. Please try again later.';
            }

            if ($formError === '') {                  // kayıt başarılı
                if ($newImage !== null && $oldImage !== null && !str_starts_with($oldImage, 'sample-')) {
                    delete_upload($oldImage);         // fotoğraf değiştiyse eskisini sil (sample-* dosyaları repoda, silinmez)
                }
                set_flash('success', $isEdit ? 'Changes to ' . $form['name'] . ' were saved.' : $form['name'] . ' was added.');
                redirect('pets.php');                 // listeye dön; mesaj orada gösterilir
            }
        }
    }
}

// ---------------------------------------------------------------------
// Sayfa bilgileri
// ---------------------------------------------------------------------
$pageTitle  = $isEdit ? 'Edit ' . $pet['name'] : 'Add a Pet';
$formAction = 'pet_form.php' . ($isEdit ? '?id=' . (int)$petId : ''); // düzenlemede id adreste kalır
$petImage   = !empty($pet['image']) ? '../uploads/pets/' . $pet['image'] : '../images/no-photo.png'; // önizlemede ilk gösterilen
$flash      = get_flash();

require_once '../includes/header.php';
?>
        <section class="form-card apply-card" aria-labelledby="pet-form-heading"><!-- forms.css: apply.php ile aynı geniş kart -->
            <h1 id="pet-form-heading"><?= e($pageTitle) ?></h1>
            <p class="form-subtitle"><?= $isEdit ? 'Update the details below and save.' : 'Fill in the details of the new pet.' ?> All fields are required unless marked optional.</p>

<?php if ($flash !== null): ?>
            <div class="<?= $flash['type'] === 'success' ? 'alert-success' : 'alert-error' ?>" role="alert"><?= e($flash['message'] ?? '') ?></div>
<?php endif; ?>

<?php if ($formError !== ''): // formun tamamıyla ilgili hata ?>
            <div class="alert-error" role="alert"><?= e($formError) ?></div>
<?php elseif ($errors !== []): // alanlarda hata var ?>
            <div class="alert-error" role="alert">Please correct the highlighted fields.</div>
<?php endif; ?>

            <form class="auth-form" id="pet-form" action="<?= e($formAction) ?>" method="POST" enctype="multipart/form-data" novalidate><!-- id ve alan adları js/pets.js ile aynı; enctype dosya yüklemek için şart -->
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>"><!-- sahte form gönderimine karşı -->

                <div class="form-group">
                    <label for="name">Name</label>
                    <input type="text" id="name" name="name" value="<?= old('name', $form['name']) ?>" maxlength="60" required><!-- old(): hatalı gönderimde yazılanı geri doldurur (e() ile) -->
<?php if (isset($errors['name'])): ?>
                    <span class="error-text" role="alert"><?= e($errors['name']) ?></span>
<?php endif; ?>
                </div>

                <div class="form-row"><!-- iki alan yan yana; telefonda alt alta (forms.css) -->
                    <div class="form-group">
                        <label for="category_id">Category</label>
                        <select id="category_id" name="category_id" required>
                            <option value="">Choose a category</option>
<?php foreach ($categories as $id => $categoryName): ?>
                            <option value="<?= (int)$id ?>"<?= $form['category_id'] === (string)$id ? ' selected' : '' ?>><?= e($categoryName) ?></option>
<?php endforeach; ?>
                        </select>
<?php if (isset($errors['category_id'])): ?>
                        <span class="error-text" role="alert"><?= e($errors['category_id']) ?></span>
<?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="breed">Breed (Optional)</label>
                        <input type="text" id="breed" name="breed" value="<?= old('breed', $form['breed']) ?>" maxlength="80">
<?php if (isset($errors['breed'])): ?>
                        <span class="error-text" role="alert"><?= e($errors['breed']) ?></span>
<?php endif; ?>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="gender">Gender</label>
                        <select id="gender" name="gender" required>
                            <option value="">Choose a gender</option>
<?php foreach ($genders as $value => $label): ?>
                            <option value="<?= e($value) ?>"<?= $form['gender'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
                        </select>
<?php if (isset($errors['gender'])): ?>
                        <span class="error-text" role="alert"><?= e($errors['gender']) ?></span>
<?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="size">Size</label>
                        <select id="size" name="size" required>
                            <option value="">Choose a size</option>
<?php foreach ($sizes as $value => $label): ?>
                            <option value="<?= e($value) ?>"<?= $form['size'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
                        </select>
<?php if (isset($errors['size'])): ?>
                        <span class="error-text" role="alert"><?= e($errors['size']) ?></span>
<?php endif; ?>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="age_months">Age in months</label>
                        <input type="number" id="age_months" name="age_months" value="<?= old('age_months', $form['age_months']) ?>" min="0" max="1200" step="1" required><!-- 15 = 1 year 3 months -->
<?php if (isset($errors['age_months'])): ?>
                        <span class="error-text" role="alert"><?= e($errors['age_months']) ?></span>
<?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="city">City</label>
                        <input type="text" id="city" name="city" value="<?= old('city', $form['city']) ?>" maxlength="60" required>
<?php if (isset($errors['city'])): ?>
                        <span class="error-text" role="alert"><?= e($errors['city']) ?></span>
<?php endif; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label for="description">Description</label>
                    <textarea id="description" name="description" maxlength="2000" required><?= old('description', $form['description']) ?></textarea>
<?php if (isset($errors['description'])): ?>
                    <span class="error-text" role="alert"><?= e($errors['description']) ?></span>
<?php endif; ?>
                </div>

                <fieldset class="form-group radio-fieldset"><!-- apply.php'deki radyo düzeni (forms.css) -->
                    <legend>Vaccinated?</legend>
                    <div class="radio-group">
                        <label class="radio-option" for="vaccinated_yes">
                            <input type="radio" id="vaccinated_yes" name="vaccinated" value="1"<?= $form['vaccinated'] === '1' ? ' checked' : '' ?> required>
                            <span>Yes</span>
                        </label>
                        <label class="radio-option" for="vaccinated_no">
                            <input type="radio" id="vaccinated_no" name="vaccinated" value="0"<?= $form['vaccinated'] === '0' ? ' checked' : '' ?> required>
                            <span>No</span>
                        </label>
                    </div>
<?php if (isset($errors['vaccinated'])): ?>
                    <span class="error-text" role="alert"><?= e($errors['vaccinated']) ?></span>
<?php endif; ?>
                </fieldset>

<?php if ($isAdopted): // sahiplenilmiş hayvan: durum seçimi gösterilmez ?>
                <div class="alert-warning" role="note">
                    Status: <strong>Adopted</strong>. This was set when an application was approved and cannot be changed here.
                </div>
<?php else: // sadece Available ve Hidden seçilebilir ?>
                <div class="form-group">
                    <label for="status">Status</label>
                    <select id="status" name="status" required>
<?php foreach ($editableStatuses as $value => $label): ?>
                        <option value="<?= e($value) ?>"<?= $form['status'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
                    </select>
<?php if (isset($errors['status'])): ?>
                    <span class="error-text" role="alert"><?= e($errors['status']) ?></span>
<?php endif; ?>
                </div>
<?php endif; ?>

                <div class="form-group">
                    <label for="image">Photo (Optional, JPG, PNG or WEBP, max 1 MB)</label>
                    <p class="image-preview-wrap">
                        <img id="image-preview" src="<?= e($petImage) ?>" alt="Photo preview" width="160"><!-- js/pets.js yeni seçilen fotoğrafı burada gösterir; sadece genişlik verildi, oran bozulmaz -->
                    </p>
                    <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp"><!-- accept: dosya penceresinde sadece resimler görünür -->
<?php if ($isEdit && !empty($pet['image'])): ?>
                    <small>Leave empty to keep the current photo.</small><!-- düzenlemede dosya seçilmezse eski fotoğraf kalır -->
<?php endif; ?>
<?php if (isset($errors['image'])): ?>
                    <span class="error-text" role="alert"><?= e($errors['image']) ?></span>
<?php endif; ?>
                </div>

                <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Save changes' : 'Add pet' ?></button>
            </form>

            <p class="form-footer-link">
                <a href="pets.php">Back to Manage Pets</a>
            </p>
        </section>
<?php require_once '../includes/footer.php'; ?>
