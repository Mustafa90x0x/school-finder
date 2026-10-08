/*
 * ربط التسميات بحقولها (فحص الوصولية في ملف التسليم: صفر حقول بلا <label> مربوطة أو aria-label).
 * كثير من النماذج تضع <x-input-label> بجوار الحقل لا حوله ولا تمرر for/id؛ هنا يُربط كل
 * .sf-label بلا for بأول حقل يليه في الحاوية نفسها، ويُنشأ للحقل id إن لم يكن له.
 */
let seq = 0;

export function linkLabels(root = document) {
    root.querySelectorAll('label.sf-label:not([for])').forEach((label) => {
        if (label.querySelector('input, select, textarea')) {
            return; // التسمية تلفّ حقلها أصلاً
        }

        let field = null;
        for (let node = label.nextElementSibling; node && !field; node = node.nextElementSibling) {
            if (node.matches('label')) {
                break; // وصلنا إلى تسمية حقل آخر
            }
            field = node.matches('input:not([type=hidden]), select, textarea')
                ? node
                : node.querySelector('input:not([type=hidden]), select, textarea');
        }

        if (!field || (field.labels && field.labels.length)) {
            return;
        }

        if (!field.id) {
            field.id = `sf-field-${++seq}`;
        }
        label.htmlFor = field.id;
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => linkLabels());
} else {
    linkLabels();
}
