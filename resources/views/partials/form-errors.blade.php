{{-- ربط أخطاء التحقق بحقولها: aria-invalid وaria-describedby ومعرّف
     لكل رسالة، وإزالة تكرار الملخص العلوي لما صار معروضًا بجانب حقله.
     بلا JavaScript يبقى ملخص الأخطاء العلوي كما هو. --}}
@if ($errors->any())
    <script>
    (function () {
        var errors = @json($errors->toArray());
        var decorated = [];
        // مفتاح خطأ فيه علامة تنصيص أو قوس (حقل مرسَل باسم
        // غريب) كان يكسر محدِّد CSS بـ SyntaxError فيموت السكربت
        // كله؛ CSS.escape يجعله قيمة حرفية آمنة داخل المحدِّد.
        function escapeSelectorValue(value) {
            return window.CSS && CSS.escape
                ? CSS.escape(value)
                : value.replace(/["\\]/g, '\\$&');
        }
        function findInputs(field) {
            var parts = field.split('.');
            var names = [field];
            if (parts.length > 1) {
                names.push(parts[0] + '[' + parts.slice(1).join('][') + ']');
                names.push(parts[0] + '[]');
            }
            for (var i = 0; i < names.length; i++) {
                var found = document.querySelectorAll('[name="' + escapeSelectorValue(names[i]) + '"]');
                if (found.length) {
                    // order.0 مع name="order[]": العنصر بنفس الترتيب.
                    if (names[i].endsWith('[]') && /^\d+$/.test(parts[1] || '')) {
                        var one = found[Number(parts[1])];
                        return one ? [one] : [];
                    }
                    return Array.prototype.slice.call(found);
                }
            }
            return [];
        }
        Object.keys(errors).forEach(function (field) {
            var inputs = findInputs(field);
            if (!inputs.length) return;
            var messages = errors[field];
            var errorId = field.replace(/[^A-Za-z0-9_-]+/g, '-') + '-error';
            var existing = document.querySelector('[data-field-error="' + escapeSelectorValue(field) + '"]');
            if (existing) {
                errorId = existing.id || errorId;
                existing.id = errorId;
                // الرسائل الثانوية لنفس الحقل لا تضيع: تُلحق بالمعروضة.
                var extra = messages.slice(1).filter(function (m) {
                    return existing.textContent.indexOf(m) === -1;
                });
                if (extra.length) {
                    existing.textContent = existing.textContent.trim() + ' ' + extra.join(' ');
                }
            } else {
                var p = document.createElement('p');
                p.id = errorId;
                p.setAttribute('data-field-error', field);
                p.className = 'mt-1 text-sm font-bold text-red-600';
                p.textContent = messages.join(' ');
                var first = inputs[0];
                if (first.type === 'radio' || first.type === 'checkbox') {
                    var box = first.closest('fieldset') || first.parentNode;
                    box.appendChild(p);
                } else if (first.parentNode && first.parentNode.classList.contains('relative')) {
                    first.parentNode.insertAdjacentElement('afterend', p);
                } else {
                    first.insertAdjacentElement('afterend', p);
                }
            }
            inputs.forEach(function (input) {
                input.setAttribute('aria-invalid', 'true');
                var described = (input.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
                if (described.indexOf(errorId) === -1) described.push(errorId);
                input.setAttribute('aria-describedby', described.join(' '));
            });
            decorated = decorated.concat(messages);
        });
        // حذف المكرر من الملخص العلوي؛ ما لا حقل له في الصفحة يبقى.
        document.querySelectorAll('[data-error-summary]').forEach(function (summary) {
            summary.querySelectorAll('li').forEach(function (li) {
                if (decorated.indexOf(li.textContent.trim()) !== -1) li.remove();
            });
            if (!summary.querySelector('li')) summary.remove();
        });
    })();
    </script>
@endif
