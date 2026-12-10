// =====================================================================
// PetPal - js/pets.js                               (Sahibi: Member 1)
// 1. Mobil menü aç/kapat        -> her sayfa        (includes/header.php)
// 2. Kartlarda anlık filtre     -> pets.php
// 3. Yüklemeden önce önizleme   -> admin/pet_form.php
// 4. Hayvan formu kontrolü      -> admin/pet_form.php
//
// footer.php bu dosyayı her sayfada yükler. Bu yüzden her bölüm önce
// kendi öğesi sayfada var mı diye bakar, yoksa hiçbir şey yapmaz.
// JavaScript sadece kolaylık sağlar; asıl kontrolü her zaman PHP yapar.
// =====================================================================

(function () {                                        // her şey bu fonksiyonun içinde: değişken adları validation.js ve admin.js ile çakışmaz
    'use strict';                                     // yazım hatalarını (tanımsız değişken gibi) hata olarak göster

    setupMobileMenu();                                // 1. bölüm
    setupLiveFilter();                                // 2. bölüm
    setupPetForm();                                   // 3. ve 4. bölüm


    // =================================================================
    // 1. MOBİL MENÜ
    // CSS, #main-nav öğesinde "is-open" sınıfı varsa menüyü gösterir.
    // =================================================================
    function setupMobileMenu() {
        const button = document.getElementById('menu-toggle'); // ☰ butonu
        const nav = document.getElementById('main-nav');       // menünün kendisi

        if (!button || !nav) {                        // sayfada menü yoksa
            return;                                   // çık
        }

        function setOpen(isOpen) {                    // menüyü aç (true) veya kapat (false)
            nav.classList.toggle('is-open', isOpen);  // sınıfı ekle ya da kaldır
            button.setAttribute('aria-expanded', String(isOpen));                  // ekran okuyucuya durumu bildir
            button.setAttribute('aria-label', isOpen ? 'Close menu' : 'Open menu'); // butonun okunan adı
        }

        button.addEventListener('click', function () {        // butona basılınca
            setOpen(!nav.classList.contains('is-open'));      // açıksa kapat, kapalıysa aç
        });

        document.addEventListener('keydown', function (event) {                    // klavyede bir tuşa basılınca
            if (event.key === 'Escape' && nav.classList.contains('is-open')) {     // Esc ise ve menü açıksa
                setOpen(false);                       // menüyü kapat
                button.focus();                       // klavye odağını butona geri ver
            }
        });
    }


    // =================================================================
    // 2. ANLIK FİLTRE (pets.php)
    // Sadece sayfaya YÜKLENMİŞ kartları gizler/gösterir. Örneğin sayfa
    // "Dog" filtresiyle açıldıysa kediler sayfada yoktur; kullanıcı "Cat"
    // seçerse "Filter butonuna bas" yazarız, çünkü onları sadece PHP getirebilir.
    // =================================================================
    function setupLiveFilter() {
        const form = document.querySelector('.filter-bar');         // filtre formu
        const grid = document.getElementById('pet-grid');           // kartların kutusu
        const countText = document.getElementById('result-count');  // "10 pets found" yazısı

        if (!form || !grid || !countText) {           // pets.php değilse veya liste boşsa
            return;                                   // çık
        }

        const cards = Array.from(grid.querySelectorAll('.pet-card')); // tüm kartlar
        const nameInput = form.elements['q'];                         // isim kutusu
        const selects = ['category', 'city', 'gender', 'size'].map(function (name) {
            return form.elements[name];               // dört açılır liste; adları karttaki data-* adlarıyla aynı
        });

        const emptyMessage = document.createElement('p');             // sonuç yoksa gösterilecek mesaj
        emptyMessage.className = 'empty-state';                       // stili style.css'te hazır
        emptyMessage.textContent = 'No pets match these filters. Try removing one of them.';
        emptyMessage.hidden = true;                                   // başta gizli
        grid.after(emptyMessage);                                     // kartların hemen altına ekle

        // PHP'nin sayfayı açarken seçili gönderdiği değer (boşsa filtre yok)
        function loadedValue(select) {
            const option = Array.from(select.options).find(function (item) {
                return item.defaultSelected;          // HTML'de "selected" yazan seçenek
            });
            return option ? option.value : '';
        }

        // Yeni seçim, yüklenmiş kartların dışındaki hayvanları da gerektiriyor mu?
        function needsServer() {
            const loadedName = simplify(nameInput.defaultValue);      // sayfa açılırken aranan isim
            if (!simplify(nameInput.value).includes(loadedName)) {    // "lu" -> "luna" daraltır, "lu" -> "pa" daraltmaz
                return true;
            }
            return selects.some(function (select) {                   // listelerden herhangi biri için
                const loaded = loadedValue(select);
                return loaded !== '' && select.value !== loaded;      // PHP filtresi vardı ve değiştirildi
            });
        }

        function applyFilter() {
            if (needsServer()) {                      // eldeki kartlar yetmiyorsa
                cards.forEach(function (card) {
                    card.style.display = '';          // mevcut kartları olduğu gibi bırak
                });
                emptyMessage.hidden = true;
                countText.textContent = 'Press Filter to update the list.'; // kullanıcıyı butona yönlendir
                return;
            }

            const searchedName = simplify(nameInput.value); // aranan isim
            let visibleCount = 0;                           // görünen kart sayacı

            cards.forEach(function (card) {
                const nameMatches = simplify(card.dataset.name).includes(searchedName); // isim uyuyor mu? (boş arama hepsine uyar)
                const selectsMatch = selects.every(function (select) {                  // dört listenin hepsi uyuyor mu?
                    return select.value === '' || card.dataset[select.name] === select.value; // "All" ya da kartın data-* değeriyle aynı
                });
                const isVisible = nameMatches && selectsMatch;

                card.style.display = isVisible ? '' : 'none'; // uymayan kartı gizle
                if (isVisible) {
                    visibleCount++;                           // uyan kartı say
                }
            });

            countText.textContent = visibleCount + (visibleCount === 1 ? ' pet' : ' pets') + ' found'; // PHP'deki yazıyla aynı biçim
            emptyMessage.hidden = visibleCount > 0;           // hiç kart kalmadıysa mesajı göster
        }

        form.addEventListener('input', applyFilter);          // kutuya yazınca veya listeden seçince çalışır
        window.addEventListener('pageshow', applyFilter);     // "Geri" tuşuyla dönünce tarayıcının hatırladığı seçimlere uy
    }

    // Metni karşılaştırmaya hazırlar: küçük harf yapar, harflerin üstündeki ve
    // altındaki işaretleri atar ("Paşa" -> "pasa"). MySQL'deki utf8mb4_unicode_ci
    // de böyle karşılaştırır; böylece anlık filtre ile Filter butonu aynı sonucu verir.
    function simplify(text) {
        return text.trim().toLowerCase()
            .normalize('NFD')                         // "ş" harfini "s" + işaret olarak ayır
            .replace(/[̀-ͯ]/g, '');         // ayrılan işaretleri sil
    }


    // =================================================================
    // 3 ve 4. HAYVAN FORMU (admin/pet_form.php)
    // Beklenen HTML:
    //   <form id="pet-form" method="post" enctype="multipart/form-data">
    //   alan adları: name, category_id, breed, gender, age_months, size,
    //                city, description, image   (pets tablosuyla aynı)
    //   her alan bir <div class="form-group"> içinde (forms.css)
    //   <img id="image-preview" src="mevcut fotoğraf veya no-photo.png" alt="...">
    // =================================================================
    function setupPetForm() {
        const form = document.getElementById('pet-form');            // hayvan ekleme/düzenleme formu

        if (!form) {                                  // bu sayfada form yoksa
            return;                                   // çık
        }

        form.noValidate = true;                       // tarayıcının kendi uyarıları yerine bizim mesajlarımız çıksın

        setupImagePreview(form);                      // fotoğraf önizlemesi

        form.addEventListener('submit', function (event) {           // form gönderilirken
            const errors = findPetErrors(form);                      // hataları bul
            let firstInvalidField = null;                            // ilk hatalı alan

            ['name', 'category_id', 'breed', 'gender', 'age_months', 'size', 'city', 'description', 'image'].forEach(function (name) {
                const field = form.elements[name];
                if (!field) {                                        // alan formda yoksa atla
                    return;
                }
                showError(field, errors[name] || '');                // hata varsa yaz, yoksa eskisini sil
                if (errors[name] && !firstInvalidField) {
                    firstInvalidField = field;                       // ilk hatalı alanı hatırla
                }
            });

            if (firstInvalidField) {                                 // en az bir hata varsa
                event.preventDefault();                              // formu gönderme
                firstInvalidField.focus();                           // ilk hatalı alana git
            }
        });
    }

    // Alanları kontrol eder; sonuç PHP'deki $errors gibi: { alan adı: mesaj }
    function findPetErrors(form) {
        const errors = {};

        function valueOf(name) {                      // alanın boşlukları atılmış değeri
            return form.elements[name] ? form.elements[name].value.trim() : '';
        }

        function checkText(name, label, maxLength) {  // zorunlu metin alanı kontrolü
            if (valueOf(name) === '') {
                errors[name] = label + ' is required.';
            } else if (valueOf(name).length > maxLength) {
                errors[name] = label + ' must not exceed ' + maxLength + ' characters.';
            }
        }

        checkText('name', 'Name', 60);                // pets.name VARCHAR(60)
        checkText('city', 'City', 60);                // pets.city VARCHAR(60)

        if (valueOf('breed').length > 80) {           // pets.breed VARCHAR(80), boş olabilir
            errors.breed = 'Breed must not exceed 80 characters.';
        }
        if (valueOf('description') === '') {          // pets.description TEXT NOT NULL
            errors.description = 'Description is required.';
        }
        if (valueOf('category_id') === '') {          // listeden seçim yapılmadıysa
            errors.category_id = 'Please choose a category.';
        }
        if (valueOf('gender') === '') {
            errors.gender = 'Please choose a gender.';
        }
        if (valueOf('size') === '') {
            errors.size = 'Please choose a size.';
        }

        const age = valueOf('age_months');            // yaş (ay olarak)
        if (!/^\d+$/.test(age) || Number(age) > 1200) { // sadece rakam ve en fazla 1200 ay (100 yıl)
            errors.age_months = 'Age must be a whole number of months between 0 and 1200.';
        }

        const imageError = findImageError(form.elements['image']);   // fotoğraf kontrolü
        if (imageError) {
            errors.image = imageError;
        }

        return errors;
    }

    // Seçilen fotoğrafın türünü ve boyutunu kontrol eder; sorun yoksa '' döner.
    // Gerçek dosya türüne (finfo) sunucuda includes/upload.php bakar.
    function findImageError(input) {
        const file = input && input.files ? input.files[0] : null;   // seçilen ilk dosya

        if (!file) {                                  // fotoğraf seçilmediyse
            return '';                                // sorun yok, fotoğraf zorunlu değil
        }
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) { // izin verilen üç tür
            return 'Please choose a JPG, PNG or WEBP image.';
        }
        if (file.size > 1024 * 1024) {                // 1 MB = 1024 * 1024 bayt
            return 'The image must not be larger than 1 MB.';
        }
        return '';
    }

    // Dosya seçilince fotoğrafı sunucuya göndermeden gösterir
    function setupImagePreview(form) {
        const input = form.elements['image'];                        // dosya seçme alanı
        const preview = document.getElementById('image-preview');    // önizleme resmi

        if (!input || !preview) {
            return;
        }

        const originalSrc = preview.src;              // mevcut fotoğraf (ya da no-photo.png)
        let previewUrl = '';                          // seçilen dosyanın geçici adresi

        input.addEventListener('change', function () {               // yeni dosya seçilince
            const error = findImageError(input);
            const file = input.files[0];

            showError(input, error);                  // hata varsa hemen göster

            if (previewUrl) {                         // önceki geçici adres varsa
                URL.revokeObjectURL(previewUrl);      // tarayıcı belleğinden sil
                previewUrl = '';
            }
            if (file && !error) {                     // geçerli bir dosya seçildiyse
                previewUrl = URL.createObjectURL(file); // dosya için geçici adres oluştur
            }
            preview.src = previewUrl || originalSrc;  // yeni fotoğrafı, yoksa eskisini göster
        });
    }

    // Alanın altına hata yazar; mesaj boşsa hatayı siler.
    // PHP'nin bastığı <span class="error-text"> ile aynı öğeyi kullanır, hata iki kez görünmez.
    function showError(field, message) {
        const group = field.closest('.form-group') || field.parentElement; // alanın kutusu
        let errorText = group.querySelector('.error-text');                // daha önce yazılmış hata

        if (message === '') {                         // hata yoksa
            if (errorText) {
                errorText.remove();                   // eski mesajı kaldır
            }
            field.removeAttribute('aria-invalid');    // alan artık geçerli
            return;
        }

        if (!errorText) {                             // henüz hata öğesi yoksa oluştur
            errorText = document.createElement('span');
            errorText.className = 'error-text';       // stili forms.css'te (M2)
            errorText.setAttribute('role', 'alert');  // ekran okuyucu hatayı okusun
            group.append(errorText);
        }
        errorText.textContent = message;              // textContent kullanılır: metin HTML olarak çalışmaz (XSS'e karşı)
        field.setAttribute('aria-invalid', 'true');   // alanın hatalı olduğunu bildir
    }
})();
