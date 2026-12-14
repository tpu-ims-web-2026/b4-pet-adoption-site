/**
 * PetPal - Client-Side Form Validation (Member 2)
 * Supports register.php, login.php, and apply.php forms.
 * Silently does nothing on pages where these forms do not exist.
 */

(function () {
    'use strict';

    var EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    var VALID_HOME_TYPES = ['apartment', 'house', 'house_garden', 'farm'];

    document.addEventListener('DOMContentLoaded', function () {
        var forms = document.querySelectorAll('form.auth-form');
        if (!forms.length) {
            return;
        }

        forms.forEach(function (form) {
            if (isRegisterForm(form)) {
                setupRegisterValidation(form);
            } else if (isApplyForm(form)) {
                setupApplyValidation(form);
            } else if (isLoginForm(form)) {
                setupLoginValidation(form);
            }
        });
    });

    function isRegisterForm(form) {
        return Boolean(
            form.elements['full_name'] &&
            form.elements['email'] &&
            form.elements['password'] &&
            form.elements['password_confirm']
        );
    }

    function isLoginForm(form) {
        return Boolean(
            form.elements['email'] &&
            form.elements['password'] &&
            !form.elements['password_confirm'] &&
            !form.elements['full_name']
        );
    }

    function isApplyForm(form) {
        return Boolean(
            form.elements['home_type'] &&
            form.elements['motivation']
        );
    }

    function showError(target, message) {
        if (!target) {
            return;
        }

        var isRadioGroup = typeof RadioNodeList !== 'undefined' && target instanceof RadioNodeList;
        var primaryElement = isRadioGroup ? target[0] : target;
        if (!primaryElement) {
            return;
        }

        var container = primaryElement.closest('.form-group') || primaryElement.parentElement;
        if (!container) {
            return;
        }

        var errorEl = container.querySelector('.error-text');

        if (!message) {
            if (errorEl) {
                errorEl.remove();
            }
            if (isRadioGroup) {
                Array.prototype.forEach.call(target, function (radio) {
                    radio.removeAttribute('aria-invalid');
                });
            } else {
                primaryElement.removeAttribute('aria-invalid');
            }
            return;
        }

        if (!errorEl) {
            errorEl = document.createElement('span');
            errorEl.className = 'error-text';
            errorEl.setAttribute('role', 'alert');
            container.appendChild(errorEl);
        }

        errorEl.textContent = message;

        if (isRadioGroup) {
            Array.prototype.forEach.call(target, function (radio) {
                radio.setAttribute('aria-invalid', 'true');
            });
        } else {
            primaryElement.setAttribute('aria-invalid', 'true');
        }
    }

    function bindLiveClear(form, fieldNames, validatorMap) {
        fieldNames.forEach(function (name) {
            var field = form.elements[name];
            if (!field) {
                return;
            }

            var elements = (typeof RadioNodeList !== 'undefined' && field instanceof RadioNodeList)
                ? Array.prototype.slice.call(field)
                : [field];

            elements.forEach(function (el) {
                var eventName = (el.type === 'radio' || el.tagName === 'SELECT') ? 'change' : 'input';
                el.addEventListener(eventName, function () {
                    var container = el.closest('.form-group');
                    if (container && container.querySelector('.error-text')) {
                        showError(field, validatorMap[name](form));
                    }
                });
            });
        });
    }

    function attachSubmitValidation(form, fieldOrder, validatorMap) {
        form.addEventListener('submit', function (event) {
            var firstInvalid = null;

            fieldOrder.forEach(function (name) {
                var field = form.elements[name];
                if (!field) {
                    return;
                }

                var errorMessage = validatorMap[name](form);
                showError(field, errorMessage);

                if (errorMessage && !firstInvalid) {
                    firstInvalid = (typeof RadioNodeList !== 'undefined' && field instanceof RadioNodeList)
                        ? field[0]
                        : field;
                }
            });

            if (firstInvalid) {
                event.preventDefault();
                firstInvalid.focus();
            }
        });

        bindLiveClear(form, fieldOrder, validatorMap);
    }

    function setupRegisterValidation(form) {
        var fieldOrder = ['full_name', 'email', 'phone', 'city', 'password', 'password_confirm'];
        var validators = {
            full_name: function (f) {
                var val = f.elements['full_name'].value.trim();
                if (val === '') {
                    return 'Full name is required.';
                }
                if (val.length < 2 || val.length > 100) {
                    return 'Full name must be between 2 and 100 characters.';
                }
                return '';
            },
            email: function (f) {
                var val = f.elements['email'].value.trim();
                if (val === '') {
                    return 'Email address is required.';
                }
                if (!EMAIL_PATTERN.test(val) || val.length > 150) {
                    return 'Please enter a valid email address.';
                }
                return '';
            },
            phone: function (f) {
                var val = f.elements['phone'].value.trim();
                if (val !== '' && val.length > 20) {
                    return 'Phone number must not exceed 20 characters.';
                }
                return '';
            },
            city: function (f) {
                var val = f.elements['city'].value.trim();
                if (val !== '' && val.length > 60) {
                    return 'City must not exceed 60 characters.';
                }
                return '';
            },
            password: function (f) {
                var val = f.elements['password'].value;
                if (val === '') {
                    return 'Password is required.';
                }
                if (val.length < 8) {
                    return 'Password must be at least 8 characters long.';
                }
                return '';
            },
            password_confirm: function (f) {
                var pass = f.elements['password'].value;
                var confirm = f.elements['password_confirm'].value;
                if (confirm === '') {
                    return 'Please confirm your password.';
                }
                if (pass !== confirm) {
                    return 'Passwords do not match.';
                }
                return '';
            }
        };

        attachSubmitValidation(form, fieldOrder, validators);

        // Re-check password_confirm error if user updates password after a mismatch
        form.elements['password'].addEventListener('input', function () {
            var confirmField = form.elements['password_confirm'];
            var container = confirmField.closest('.form-group');
            if (container && container.querySelector('.error-text')) {
                showError(confirmField, validators.password_confirm(form));
            }
        });
    }

    function setupLoginValidation(form) {
        var fieldOrder = ['email', 'password'];
        var validators = {
            email: function (f) {
                var val = f.elements['email'].value.trim();
                if (val === '') {
                    return 'Email address is required.';
                }
                if (!EMAIL_PATTERN.test(val)) {
                    return 'Please enter a valid email address.';
                }
                return '';
            },
            password: function (f) {
                var val = f.elements['password'].value;
                if (val === '') {
                    return 'Password is required.';
                }
                return '';
            }
        };

        attachSubmitValidation(form, fieldOrder, validators);
    }

    function setupApplyValidation(form) {
        var fieldOrder = ['home_type', 'has_other_pets', 'experience', 'motivation'];
        var validators = {
            home_type: function (f) {
                var val = f.elements['home_type'].value.trim();
                if (VALID_HOME_TYPES.indexOf(val) === -1) {
                    return 'Please select a valid home type.';
                }
                return '';
            },
            has_other_pets: function (f) {
                var checked = f.querySelector('input[name="has_other_pets"]:checked');
                if (!checked || (checked.value !== '0' && checked.value !== '1')) {
                    return 'Please indicate whether you currently have other pets.';
                }
                return '';
            },
            experience: function (f) {
                var val = f.elements['experience'].value.trim();
                if (val !== '' && val.length > 500) {
                    return 'Pet care experience must not exceed 500 characters.';
                }
                return '';
            },
            motivation: function (f) {
                var val = f.elements['motivation'].value.trim();
                if (val === '') {
                    return 'Please tell us why you would like to adopt this pet.';
                }
                if (val.length < 20) {
                    return 'Please write at least 20 characters explaining your motivation.';
                }
                if (val.length > 2000) {
                    return 'Motivation must not exceed 2000 characters.';
                }
                return '';
            }
        };

        attachSubmitValidation(form, fieldOrder, validators);
    }
})();
