/**
 * Jarvis → Asistan (/panel/jarvis, /panel/jarvis/5): etkin yapay zekâ sağlayıcısıyla sohbet; Jarvis
 * becerilerini (site özeti, sözleşme araçları, açık paketlerinkiler) araç olarak kullanır. Araç kartının simgesi, özeti,
 * kaydı ve satırları becerinin görünümünden gelir (sunucuda PresentsResult); ekran beceri adı bilmez. Sunucu döngüyü
 * kısa parçalarda çalıştırır; yanıt "bekliyor" dönerse ekran kendisi sürdürür (`/continue`).
 *
 * Sağlayıcı, anahtar, model, düşünme düzeyi ve web araması Ayarlar > Yapay zekâ'da (system.js kmAi).
 *
 * İki yüzeyde (6.0, K21, K92): yönetimde `/yonetim/jarvis`, app'te `/app/jarvis`; adresler yüzeyin (shell/nav.js).
 * App'te araçlar kişinin çalışma alanıyla sınırlı (sunucu süzer, SkillRegistry::allowed).
 */
import { hasRoute, href, replaceUrl } from '../shell/nav.js';
import { api } from './api.js';
import { fmt } from '../domain/format.js';
import { markdown } from './markdown.js';
import { toast } from '../ui/toast.js';
import { confirmAction } from '../ui/confirm/confirm.js';
import { t } from '../shell/i18n.js';

const SUGGESTIONS = [
    t('jarvis.suggest.scan'),
    t('jarvis.suggest.check'),
    t('jarvis.suggest.ideas'),
    t('jarvis.suggest.site'),
];
const MAX_CONTINUE = 6;

/** Adresin sohbet kimliği (app'te metin gelir). */
const num = (value) => (value ? Number(value) || null : null);

export function kmJarvis(initialId = null) {
    return {
        // init / destroy'da atananlar burada tanımlı olmalı: Alpine bileşende olmayan özelliği en dıştaki bileşene
        // (panel) yazar; ör. kapanan görünümün `destroyed`'ı sonraki görünüme geçerdi.
        _route: null,
        fmt,
        markdown,
        suggestions: SUGGESTIONS,
        conversations: [],
        listLoading: true,
        current: null,
        transcript: [],
        pending: false,
        /** Operatör: onay bekleyen yazma önerileri (kodmob-core Jarvis\Assistant\JarvisActions). */
        actions: [],
        deciding: null,
        error: null,
        text: '',
        sending: false,
        loadingConversation: false,
        expanded: {},
        ai: null,


        async init() {
            this._route = (e) => {
                const id = num(e.detail.id);
                if (e.detail.view === 'jarvis' && id && id !== this.current?.id) this.open(id);
            };
            window.addEventListener('km-route', this._route);
            await Promise.all([this.loadAi(), this.loadList()]);
            const id = num(initialId) || this.conversations[0]?.id || null;
            if (id) await this.open(id, false);
        },

        destroy() {
            window.removeEventListener('km-route', this._route);
        },

        // ------------------------------------------------------------ yapay zekâ (ayarları Ayarlar > Yapay zekâ)
        async loadAi() {
            try {
                this.ai = (await api.jarvis()).ai;
            } catch (error) {
                toast.error(error);
            }
        },

        /** Sağlayıcı ve anahtar Ayarlar > Yapay zekâ'da (km_manage_ai); yetkisi olmayana bilgi verilir. */
        openSettings() {
            if (!this.$store.session.can('km_manage_ai')) {
                toast.info(t('jarvis.settingsByAdmin'));
                return;
            }
            window.dispatchEvent(new CustomEvent('km-navigate', { detail: { url: href('settings', { tab: 'ai' }) } }));
        },

        get activeProvider() {
            return this.ai?.providers?.find((p) => p.key === this.ai.provider) || null;
        },

        get modelLabel() {
            const provider = this.activeProvider;
            const model = this.current?.model || provider?.model || '';
            const label = provider?.models?.find((m) => m.id === model)?.label?.replace(/\s*\(.*\)$/, '');
            return label || model;
        },

        // ------------------------------------------------------------ sohbetler
        async loadList() {
            try {
                this.conversations = (await api.conversations()).items || [];
            } catch (error) {
                toast.error(error);
            } finally {
                this.listLoading = false;
            }
        },

        async open(id, updateHash = true) {
            this.loadingConversation = true;
            try {
                this.apply(await api.conversation(id));
                if (updateHash) replaceUrl(href('jarvis', { id }));
                this.$nextTick(() => this.scrollDown());
                if (this.pending) this.continueRun();
            } catch (error) {
                toast.error(error);
            } finally {
                this.loadingConversation = false;
            }
        },

        async create() {
            try {
                const conversation = await api.conversationCreate();
                this.conversations.unshift(conversation);
                this.apply({ conversation, transcript: [], pending: false, error: null });
                replaceUrl(href('jarvis', { id: conversation.id }));
                this.$nextTick(() => this.$refs.composer?.focus());
                return conversation;
            } catch (error) {
                toast.error(error);
                return null;
            }
        },

        async remove(conversation) {
            if (!(await confirmAction({ title: t('jarvis.deleteTitle'), message: t('files.deleteText', { name: conversation.title }), confirmText: t('ui.delete'), tone: 'danger' }))) return;
            try {
                await api.conversationDelete(conversation.id);
                this.conversations = this.conversations.filter((c) => c.id !== conversation.id);
                if (this.current?.id === conversation.id) {
                    this.current = null;
                    this.transcript = [];
                    replaceUrl(href('jarvis'));
                }
            } catch (error) {
                toast.error(error);
            }
        },

        apply(res) {
            this.current = res.conversation;
            this.transcript = res.transcript || [];
            this.pending = !!res.pending;
            this.actions = res.actions || [];
            this.error = res.error || null;
            const i = this.conversations.findIndex((c) => c.id === res.conversation.id);
            if (i >= 0) this.conversations[i] = res.conversation;
        },

        // ------------------------------------------------------------ mesaj
        async send(textOverride = null) {
            const text = (textOverride ?? this.text).trim();
            if (!text || this.sending) return;
            if (!this.ai?.configured) {
                this.openSettings();
                return;
            }
            if (!this.current && !(await this.create())) return;
            this.sending = true;
            this.error = null;
            this.text = '';
            // İyimser: mesaj hemen görünsün.
            this.transcript = [...this.transcript, { id: `tmp-${Date.now()}`, role: 'user', text }];
            this.$nextTick(() => this.scrollDown());
            try {
                this.apply(await api.conversationSend(this.current.id, text));
                this.bumpList();
                if (this.pending) await this.continueRun(true);
            } catch (error) {
                this.error = { message: error.message };
                if (error.code === 'km_ai_not_configured') this.openSettings();
                await this.reload();
            } finally {
                this.sending = false;
                this.$nextTick(() => this.scrollDown());
            }
        },

        async continueRun(inner = false) {
            if (!inner) this.sending = true;
            try {
                for (let i = 0; i < MAX_CONTINUE && this.pending && !this.error; i++) {
                    this.apply(await api.conversationContinue(this.current.id));
                    this.$nextTick(() => this.scrollDown());
                }
            } catch (error) {
                this.error = { message: error.message };
            } finally {
                if (!inner) this.sending = false;
            }
        },

        async reload() {
            if (!this.current) return;
            try {
                this.apply(await api.conversation(this.current.id));
            } catch {
                /* ekrandaki hal kalır */
            }
        },

        bumpList() {
            const i = this.conversations.findIndex((c) => c.id === this.current.id);
            if (i > 0) this.conversations.unshift(...this.conversations.splice(i, 1));
        },

        onKey(event) {
            if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
                event.preventDefault();
                this.send();
            }
        },

        autosize(el) {
            el.style.height = 'auto';
            el.style.height = `${Math.min(el.scrollHeight, 220)}px`;
        },

        scrollDown() {
            const el = this.$refs.scroller;
            if (el) el.scrollTop = el.scrollHeight;
        },

        // ------------------------------------------------------------ araç kartları
        toggle(part) {
            this.expanded[part.id] = !this.expanded[part.id];
        },

        isOpen(part) {
            return !!this.expanded[part.id];
        },

        /** Bu araç çağrısı onay bekleyen bir öneri mi (Operatör). */
        actionFor(part) {
            return this.actions.find((a) => a.tool_use_id === part.id) || null;
        },

        /** Öneriyi onayla ya da reddet: araç kullanıcının adına çalışır, Jarvis sürer. */
        async decide(action, approve) {
            if (this.deciding) return;
            this.deciding = action.id;
            try {
                this.apply(await api.jarvisDecide(action.id, approve));
                toast.success(approve ? t('jarvis.approved') : t('jarvis.rejected'));
                if (this.pending) await this.continueRun(true);
            } catch (error) {
                toast.error(error);
            } finally {
                this.deciding = null;
            }
        },

        /** Araç kartının tek satırlık özeti: becerinin görünümünden (sunucu, Jarvis PresentsResult). */
        toolSummary(part) {
            if (part.result === null) return this.actionFor(part) ? t('jarvis.awaiting') : t('jarvis.running');
            if (part.is_error) return typeof part.result === 'string' ? part.result : t('jarvis.error');
            return part.view?.summary || '';
        },

        /** Kartın panel bağlantısı; sayfası bu panelde yoksa (modül kapalı) boş. */
        cardHref(card) {
            const link = card?.link;
            return link && hasRoute(link.route) ? href(link.route, link.params || {}) : '';
        },

        /** Rozet (sunucunun { label, tone }'u) sınıfı. */
        badgeCls(badge) {
            return `badge-${badge?.tone || 'neutral'}`;
        },

        pretty(value) {
            return JSON.stringify(value, null, 2);
        },
    };
}
