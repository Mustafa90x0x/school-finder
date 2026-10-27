// EduHub landing — the only script loaded by the public pages.
// Boots Alpine itself (mirrors resources/js/app.js), registers the landing
// components, then hydrates lucide icons. The panel keeps resources/js/app.js
// untouched, so both entry points own their own Alpine instance.
import Alpine from 'alpinejs';
import {
    createIcons,
    ArrowLeft,
    ArrowRight,
    BarChart3,
    Bell,
    BookOpen,
    Building2,
    CalendarCheck,
    CalendarDays,
    Check,
    CheckCircle2,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    ClipboardList,
    Clock,
    Code2,
    Download,
    Eye,
    FileCheck,
    FileText,
    Filter,
    Flame,
    Globe,
    GraduationCap,
    Image,
    Layers,
    LayoutDashboard,
    Lock,
    Mail,
    MapPin,
    Megaphone,
    Menu,
    MessageSquare,
    MousePointerClick,
    Palette,
    Pause,
    Phone,
    PieChart,
    Play,
    Plus,
    RefreshCw,
    Search,
    Send,
    Settings,
    Share2,
    ShieldCheck,
    Smartphone,
    Sparkles,
    Star,
    Target,
    TrendingUp,
    UserCheck,
    Users,
    Video,
    Wallet,
    X,
    Zap,
} from 'lucide';

// Keyed exactly like data-lucide values after toPascalCase() (replaceElement).
const icons = {
    ArrowLeft,
    ArrowRight,
    BarChart3,
    Bell,
    BookOpen,
    Building2,
    CalendarCheck,
    CalendarDays,
    Check,
    CheckCircle2,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    ClipboardList,
    Clock,
    Code2,
    Download,
    Eye,
    FileCheck,
    FileText,
    Filter,
    Flame,
    Globe,
    GraduationCap,
    Image,
    Layers,
    LayoutDashboard,
    Lock,
    Mail,
    MapPin,
    Megaphone,
    Menu,
    MessageSquare,
    MousePointerClick,
    Palette,
    Pause,
    Phone,
    PieChart,
    Play,
    Plus,
    RefreshCw,
    Search,
    Send,
    Settings,
    Share2,
    ShieldCheck,
    Smartphone,
    Sparkles,
    Star,
    Target,
    TrendingUp,
    UserCheck,
    Users,
    Video,
    Wallet,
    X,
    Zap,
};

// Hydrate before Alpine starts: directives live on parent elements, never on
// the <i data-lucide> placeholders, so replacement is safe in either order
// and there is no window where Alpine tracks a detached node.
createIcons({ icons });

window.Alpine = Alpine;

// ---------------------------------------------------------------- drawer bus
// src/lib/drawer-control.ts — any button can ask a mounted drawer to open.
window.openDrawer = (id) => window.dispatchEvent(new CustomEvent('eduhub:open-drawer', { detail: id }));
window.addEventListener('eduhub:open-drawer', (event) => {
    window.Alpine.store('drawers').open(event.detail);
});

// Page-wide root: Alpine's start() only walks [x-data] subtrees, so the bento
// grid triggers (outside any feature x-data) need a page scope to be bound.
Alpine.data('eduhubPage', () => ({}));

Alpine.store('drawers', {
    current: null,
    lastTrigger: null,
    open(id) {
        if (this.current === id) return;
        this.lastTrigger = document.activeElement;
        this.current = id;
        document.body.style.overflow = 'hidden';
    },
    close() {
        if (this.current === null) return;
        this.current = null;
        document.body.style.overflow = '';
        const trigger = this.lastTrigger;
        this.lastTrigger = null;
        if (trigger && typeof trigger.focus === 'function') trigger.focus();
    },
});

// --------------------------------------------------------------- site header
// Mobile navigation disclosure: Escape closes and restores focus to the menu
// button; activating a link focuses the destination section (index.tsx).
Alpine.data('siteHeader', () => ({
    menuOpen: false,
    focusSection(href) {
        this.menuOpen = false;
        requestAnimationFrame(() => {
            const section = document.getElementById(href.slice(1));
            if (!section) return;
            section.tabIndex = -1;
            section.focus({ preventScroll: true });
        });
    },
    onEscape() {
        if (!this.menuOpen) return;
        this.menuOpen = false;
        this.$refs.menuButton?.focus();
    },
}));

// ------------------------------------------------------------ sticky bar
// WhatsApp bubble + phone action bar hide while #contact or the footer is on
// screen (src/components/sticky-conversion-bar.tsx).
Alpine.data('stickyBar', () => ({
    hidden: false,
    init() {
        if (!window.IntersectionObserver) return;
        const seen = new Map();
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => seen.set(entry.target, entry.isIntersecting));
            this.hidden = Array.from(seen.values()).some(Boolean);
        }, { threshold: 0 });
        [document.getElementById('contact'), document.querySelector('footer')]
            .filter((element) => element !== null)
            .forEach((element) => observer.observe(element));
    },
}));

// --------------------------------------------------------------- demo form
// Validation messages and payload mirror src/components/demo-request-form.tsx
// and src/lib/demo-requests.ts; the server stores an M02 Opportunity.
Alpine.data('demoForm', (options = {}) => ({
    cfg: {
        action: options.action || '/demo-requests',
        source: options.source || 'EduHub',
        sourceFeature: options.sourceFeature || null,
        sourceCta: options.sourceCta || null,
        feature: options.feature || null,
        originFromSession: Boolean(options.originFromSession),
        clientValidate: options.clientValidate !== false,
    },
    values: { name: '', phone: '', institution: '', email: '', notes: '' },
    errors: {},
    sending: false,
    failed: false,
    sent: false,
    validate() {
        const errors = {};
        const name = this.values.name.trim();
        const institution = this.values.institution.trim();
        const phone = this.values.phone.trim();
        const email = this.values.email.trim();
        const notes = this.values.notes.trim();
        if (!name) errors.name = 'الاسم مطلوب';
        else if (name.length > 100) errors.name = 'الاسم يجب أن يكون أقل من 100 حرف';
        if (institution && institution.length > 100) errors.institution = 'اسم المؤسسة يجب أن يكون أقل من 100 حرف';
        if (!phone) errors.phone = 'رقم الهاتف مطلوب';
        else if (!/^[+0-9()\-\s]{7,20}$/.test(phone)) errors.phone = 'أدخل رقم هاتف صحيحًا';
        if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) errors.email = 'أدخل بريدًا إلكترونيًا صحيحًا';
        else if (email.length > 255) errors.email = 'البريد الإلكتروني يجب أن يكون أقل من 255 حرفًا';
        if (notes.length > 1000) errors.notes = 'الملاحظات يجب أن تكون أقل من 1000 حرف';
        return errors;
    },
    payload() {
        let feature = this.cfg.sourceFeature || 'contact';
        let cta = this.cfg.sourceCta;
        if (this.cfg.originFromSession) {
            const fromHero = sessionStorage.getItem('sf-lead-origin') === 'hero';
            feature = fromHero ? 'hero' : 'contact';
            cta = fromHero ? 'hero_request_demo' : 'contact_form';
        }
        return {
            source: this.cfg.source,
            source_feature: feature,
            source_cta: cta,
            name: this.values.name.trim(),
            phone: this.values.phone.trim(),
            institution: this.values.institution.trim() || null,
            email: this.values.email.trim() || null,
            notes: this.values.notes.trim() || null,
        };
    },
    async submit(event) {
        event.preventDefault();
        if (this.cfg.clientValidate) {
            const next = this.validate();
            this.errors = next;
            if (Object.keys(next).length > 0) return;
        }
        this.sending = true;
        this.failed = false;
        try {
            const response = await fetch(this.cfg.action, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(this.payload()),
            });
            if (response.status === 422) {
                // تحقق الخادم بنفس رسائل النموذج: الرسالة الأولى لكل حقل.
                const body = await response.json().catch(() => null);
                const raw = body?.errors || {};
                const mapped = {};
                Object.keys(raw).forEach((field) => {
                    mapped[field] = Array.isArray(raw[field]) ? raw[field][0] : raw[field];
                });
                if (Object.keys(mapped).length > 0) {
                    this.errors = mapped;
                    return;
                }
                throw new Error('validation failed');
            }
            if (!response.ok) throw new Error('request failed');
            this.sent = true;
        } catch (error) {
            this.failed = true;
        } finally {
            this.sending = false;
        }
    },
    reset() {
        this.values = { name: '', phone: '', institution: '', email: '', notes: '' };
        this.errors = {};
        this.sent = false;
        this.failed = false;
    },
}));

// ------------------------------------------------------------- feature drawer
// Shared presentation shell (src/components/ui/sheet.tsx behaviour): one drawer
// open at a time, overlay click/Escape closes, focus moves into the panel and
// returns to the trigger, Tab is trapped, the CTA jumps to the demo tab and
// scrolls the panel back to the top.
Alpine.data('eduhubDrawer', (id) => ({
    id,
    tab: 'overview',
    get open() {
        return Alpine.store('drawers').current === id;
    },
    openDrawer() {
        Alpine.store('drawers').open(id);
    },
    close() {
        Alpine.store('drawers').close();
    },
    requestDemo() {
        this.tab = 'demo';
        this.$refs.panel?.scrollTo({ top: 0 });
    },
    onEscape() {
        if (!this.open) return;
        // An inner fullscreen viewer (gallery) owns the Escape key while mounted.
        if (document.querySelector('[data-gallery-fullscreen]')) return;
        this.close();
    },
    trapTab(event) {
        const panel = this.$refs.panel;
        if (!panel) return;
        const focusables = Array.from(
            panel.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), textarea:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])'),
        ).filter((element) => element.offsetParent !== null || element === document.activeElement);
        if (focusables.length === 0) return;
        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    },
    init() {
        this.$watch('open', (isOpen) => {
            if (!isOpen) return;
            this.tab = 'overview';
            this.$nextTick(() => this.$refs.panel?.focus());
        });
    },
}));

// ---------------------------------------------------------- gallery fullscreen
// Institution-profile photo viewer (institution-profile-drawer.tsx Gallery):
// keeps its own index/fullscreen state, owns ArrowLeft/Right and Escape while
// the fullscreen viewer is mounted (the drawer's Escape is guarded above).
Alpine.data('eduhubGallery', (options = {}) => ({
    items: options.items || [],
    index: 0,
    fullscreen: false,
    get current() {
        return this.items[this.index] || this.items[0];
    },
    go(step) {
        const total = this.items.length;
        if (!total) return;
        this.index = (this.index + step + total) % total;
    },
    onKeydown(event) {
        if (!this.fullscreen) return;
        if (event.key === 'Escape') {
            this.fullscreen = false;
        } else if (event.key === 'ArrowLeft') {
            this.go(1);
        } else if (event.key === 'ArrowRight') {
            this.go(-1);
        }
    },
    init() {
        this.$watch('fullscreen', (value) => {
            if (value) this.$nextTick(() => this.$refs.closeGallery?.focus());
        });
    },
}));

Alpine.start();

// -------------------------------------------------------------- scroll reveal
// One page-scoped IntersectionObserver (threshold 0.08) that honours live
// prefers-reduced-motion changes; content stays visible without JS because the
// CSS animation only runs on .is-revealed (AGENTS.md convention).
function initScrollReveal() {
    const page = document.querySelector('.school-page');
    if (!page || !window.IntersectionObserver) return;
    const motionPreference = window.matchMedia('(prefers-reduced-motion: reduce)');
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            entry.target.classList.add('is-revealed');
            observer.unobserve(entry.target);
        });
    }, { threshold: 0.08 });
    const updateMotion = () => {
        observer.disconnect();
        if (motionPreference.matches) {
            page.querySelectorAll('[data-scroll-reveal]').forEach((element) => element.classList.remove('is-revealed'));
            return;
        }
        page.querySelectorAll('[data-scroll-reveal]:not(.is-revealed)').forEach((element) => observer.observe(element));
    };
    updateMotion();
    motionPreference.addEventListener('change', updateMotion);
}

initScrollReveal();
