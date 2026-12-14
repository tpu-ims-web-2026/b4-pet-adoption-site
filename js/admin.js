/* =====================================================================
   PetPal - js/admin.js                                (Owner: Member 3)
   1. Confirmation dialogs for approve, reject, role/status and delete
   2. Instant live search filtering on admin tables
   3. Contact form validation and live character counter on about.php
   ===================================================================== */

(function () {
    'use strict';

    /**
     * 1. Confirmation dialogs for forms and submit buttons with data-confirm.
     */
    function initConfirmDialogs() {
        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (!(form instanceof HTMLFormElement)) {
                return;
            }

            var message = '';
            if (event.submitter && event.submitter.hasAttribute('data-confirm')) {
                message = event.submitter.getAttribute('data-confirm') || '';
            } else if (form.hasAttribute('data-confirm')) {
                message = form.getAttribute('data-confirm') || '';
            }

            if (message !== '' && !window.confirm(message)) {
                event.preventDefault();
            }
        });
    }

    /**
     * 2. Live search filter for admin data tables using data-table-search="<table-id>".
     */
    function initTableLiveSearch() {
        var inputs = document.querySelectorAll('input[data-table-search]');

        inputs.forEach(function (input) {
            var tableId = input.getAttribute('data-table-search');
            if (!tableId) {
                return;
            }

            var table = document.getElementById(tableId);
            if (!table || !table.tBodies.length) {
                return;
            }

            var tbody = table.tBodies[0];
            var rows = Array.prototype.slice.call(tbody.rows);

            var emptyNotice = document.createElement('p');
            emptyNotice.className = 'empty-state';
            emptyNotice.textContent = 'No rows match your search.';
            emptyNotice.hidden = true;
            if (table.parentNode) {
                table.parentNode.appendChild(emptyNotice);
            }

            function filterRows() {
                var query = input.value.trim().toLowerCase();
                var visibleCount = 0;

                rows.forEach(function (row) {
                    var text = (row.textContent || '').toLowerCase();
                    var matches = query === '' || text.indexOf(query) !== -1;
                    row.hidden = !matches;
                    if (matches) {
                        visibleCount += 1;
                    }
                });

                emptyNotice.hidden = visibleCount > 0;
            }

            input.addEventListener('input', filterRows);
        });
    }

    /**
     * 3. Contact form validation and live character counter on about.php.
     */
    function initContactForm() {
        var form = document.getElementById('contact-form');
        if (!form) {
            return;
        }

        var nameInput = document.getElementById('name');
        var emailInput = document.getElementById('email');
        var subjectInput = document.getElementById('subject');
        var bodyInput = document.getElementById('body');
        var counter = document.getElementById('body-counter');
        var maxBodyLength = 1000;

        function updateCounter() {
            if (!bodyInput || !counter) {
                return;
            }
            var length = bodyInput.value.length;
            counter.textContent = length + ' / ' + maxBodyLength + ' characters';
            counter.style.color = length > maxBodyLength ? 'var(--color-error, #c62828)' : '';
        }

        if (bodyInput && counter) {
            updateCounter();
            bodyInput.addEventListener('input', updateCounter);
        }

        function clearFieldErrors() {
            var oldErrors = form.querySelectorAll('.js-error');
            oldErrors.forEach(function (el) {
                el.remove();
            });
        }

        function showFieldError(field, message) {
            if (!field || !field.parentNode) {
                return;
            }
            var span = document.createElement('span');
            span.className = 'error-text js-error';
            span.setAttribute('role', 'alert');
            span.textContent = message;
            field.parentNode.appendChild(span);
        }

        form.addEventListener('submit', function (event) {
            clearFieldErrors();
            var firstInvalid = null;

            function markInvalid(field, message) {
                showFieldError(field, message);
                if (!firstInvalid) {
                    firstInvalid = field;
                }
            }

            var nameVal = nameInput ? nameInput.value.trim() : '';
            if (nameVal === '') {
                markInvalid(nameInput, 'Please enter your name.');
            } else if (nameVal.length > 100) {
                markInvalid(nameInput, 'Name must not exceed 100 characters.');
            }

            var emailVal = emailInput ? emailInput.value.trim() : '';
            var emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (emailVal === '') {
                markInvalid(emailInput, 'Please enter your email address.');
            } else if (emailVal.length > 150 || !emailPattern.test(emailVal)) {
                markInvalid(emailInput, 'Please enter a valid email address.');
            }

            var subjectVal = subjectInput ? subjectInput.value.trim() : '';
            if (subjectVal === '') {
                markInvalid(subjectInput, 'Please enter a subject.');
            } else if (subjectVal.length > 120) {
                markInvalid(subjectInput, 'Subject must not exceed 120 characters.');
            }

            var bodyVal = bodyInput ? bodyInput.value.trim() : '';
            if (bodyVal === '') {
                markInvalid(bodyInput, 'Please write your message.');
            } else if (bodyVal.length < 10) {
                markInvalid(bodyInput, 'Message must be at least 10 characters long.');
            } else if (bodyVal.length > maxBodyLength) {
                markInvalid(bodyInput, 'Message must not exceed ' + maxBodyLength + ' characters.');
            }

            if (firstInvalid) {
                event.preventDefault();
                firstInvalid.focus();
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initConfirmDialogs();
        initTableLiveSearch();
        initContactForm();
    });
})();
