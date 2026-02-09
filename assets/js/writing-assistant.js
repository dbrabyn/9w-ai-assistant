/**
 * 9W AI Writing Assistant — Editor UI
 *
 * Detects text fields (native WP + ACF) and injects a compact AI trigger.
 * Phase 2: text, textarea, wysiwyg (TinyMCE), post title, post content, excerpt.
 */

(function () {
    'use strict';

    const { ajaxUrl, nonce, postId, i18n, languages } = window.nwaiData || {};

    if (!ajaxUrl || !nonce) {
        return;
    }

    /* ═══════════════════════════════════════
       Lucide SVG icons (inline, 16×16)
       ═══════════════════════════════════════ */

    const ICONS = {
        sparkles: '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9.937 15.5A2 2 0 0 0 8.5 14.063l-6.135-1.582a.5.5 0 0 1 0-.962L8.5 9.936A2 2 0 0 0 9.937 8.5l1.582-6.135a.5.5 0 0 1 .963 0L14.063 8.5A2 2 0 0 0 15.5 9.937l6.135 1.581a.5.5 0 0 1 0 .964L15.5 14.063a2 2 0 0 0-1.437 1.437l-1.582 6.135a.5.5 0 0 1-.963 0z"/><path d="M20 3v4"/><path d="M22 5h-4"/></svg>',
        penLine: '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.376 3.622a1 1 0 0 1 3.002 3.002L7.368 18.635a2 2 0 0 1-.855.506l-2.872.838a.5.5 0 0 1-.62-.62l.838-2.872a2 2 0 0 1 .506-.854z"/><path d="m15 5 3 3"/></svg>',
        refreshCw: '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M3 21v-5h5"/></svg>',
        check: '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>',
        x: '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>',
        pencil: '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z"/><path d="m15 5 4 4"/></svg>',
        minus: '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/></svg>',
        plus: '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="M12 5v14"/></svg>',
        chevronDown: '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>',
    };

    function icon(name) {
        return ICONS[name] || '';
    }

    /* ═══════════════════════════════════════
       TinyMCE content helpers
       ═══════════════════════════════════════ */

    /**
     * Get text content from a TinyMCE editor or a fallback textarea.
     */
    function getEditorContent(editorId) {
        const editor = window.tinymce?.get(editorId);
        if (editor && !editor.isHidden()) {
            return editor.getContent({ format: 'text' });
        }
        // Fallback to the textarea (text tab).
        const textarea = document.getElementById(editorId);
        return textarea ? textarea.value : '';
    }

    /**
     * Set content in a TinyMCE editor or its fallback textarea.
     */
    function setEditorContent(editorId, html) {
        const editor = window.tinymce?.get(editorId);
        if (editor && !editor.isHidden()) {
            editor.setContent(html);
            editor.fire('change');
        } else {
            const textarea = document.getElementById(editorId);
            if (textarea) {
                textarea.value = html;
                textarea.dispatchEvent(new Event('input', { bubbles: true }));
                textarea.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }
    }

    /**
     * Get the raw HTML from a TinyMCE editor (for improve/shorter/longer modes).
     */
    function getEditorHtml(editorId) {
        const editor = window.tinymce?.get(editorId);
        if (editor && !editor.isHidden()) {
            return editor.getContent();
        }
        const textarea = document.getElementById(editorId);
        return textarea ? textarea.value : '';
    }

    /* ═══════════════════════════════════════
       Main class
       ═══════════════════════════════════════ */

    class WritingAssistant {
        constructor() {
            /** @type {Set<string>} Track injected repeater keys to avoid duplicates. */
            this.injectedRepeaters = new Set();

            /** Current language — default from localized data or Polylang post language. */
            const langKeys = Object.keys(languages || {});
            this.language = this.detectPostLanguage() || langKeys[0] || document.documentElement.lang?.substring(0, 2) || 'fr';

            /** Whether to show language toggle (only when 2+ languages). */
            this.hasMultipleLanguages = langKeys.length > 1;

            this.init();
        }

        /**
         * Detect the post-level language from Polylang or WPML.
         */
        detectPostLanguage() {
            // Polylang: hidden select or input on the edit screen.
            const pllSelect = document.querySelector('select[name="post_lang_choice"]');
            if (pllSelect) {
                return pllSelect.value || null;
            }
            const pllInput = document.querySelector('input[name="post_lang_choice"]');
            if (pllInput) {
                return pllInput.value || null;
            }

            // WPML: hidden input.
            const wpmlInput = document.querySelector('input[name="icl_post_language"]');
            if (wpmlInput) {
                return wpmlInput.value || null;
            }

            return null;
        }

        init() {
            // Wait for ACF fields to be ready.
            if (window.acf) {
                window.acf.addAction('ready', () => this.detectFields());
                window.acf.addAction('append', ($el) => {
                    const scope = $el instanceof jQuery ? $el[0] : $el;
                    this.detectFields(scope);
                });
            } else {
                document.addEventListener('DOMContentLoaded', () => this.detectFields());
            }

            // Also run on DOMContentLoaded for native fields.
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', () => this.detectFields());
            } else {
                this.detectFields();
            }

            // Listen for Polylang language changes.
            const pllSelect = document.querySelector('select[name="post_lang_choice"]');
            if (pllSelect) {
                pllSelect.addEventListener('change', () => {
                    this.language = pllSelect.value;
                    // Update all language toggles.
                    document.querySelectorAll('.nwai-lang-btn').forEach((b) => {
                        b.classList.toggle('nwai-lang-active', b.dataset.lang === this.language);
                    });
                });
            }
        }

        /**
         * Detect all supported text fields and inject the AI trigger.
         */
        detectFields(scope = document) {
            // Native WP: Post title.
            const titleInput = scope.querySelector?.('#title') || document.getElementById('title');
            if (titleInput && !titleInput.closest('.nwai-input-row')) {
                this.injectTrigger(titleInput, 'post_title', 'text');
            }

            // Native WP: Excerpt.
            const excerptEl = scope.querySelector?.('#excerpt') || document.getElementById('excerpt');
            if (excerptEl && !excerptEl.closest('.nwai-input-row')) {
                this.injectTrigger(excerptEl, 'excerpt', 'textarea');
            }

            // Native WP: Post content (TinyMCE).
            this.detectWpContent(scope);

            // ACF fields.
            const acfFields = scope.querySelectorAll?.('.acf-field') || [];
            acfFields.forEach((fieldEl) => {
                this.processAcfField(fieldEl);
            });

            // ACF repeater fields — bulk fill button.
            const repeaters = scope.querySelectorAll?.('.acf-field[data-type="repeater"]') || [];
            repeaters.forEach((repeaterEl) => {
                this.processRepeaterField(repeaterEl);
            });
        }

        /**
         * Detect the native WP content editor (TinyMCE).
         */
        detectWpContent(scope) {
            const postdivrich = scope.querySelector?.('#postdivrich') || document.getElementById('postdivrich');
            if (!postdivrich) {
                return;
            }

            // The WP content editor uses TinyMCE with id="content".
            const wrap = postdivrich.querySelector('#wp-content-wrap');
            if (!wrap) return;

            this.injectWysiwygPanel(wrap, 'content', 'post_content');
        }

        /**
         * Process a single ACF field — supports text, textarea, wysiwyg,
         * and recursively handles repeater/group/flexible content subfields.
         */
        processAcfField(fieldEl) {
            const type = fieldEl.dataset.type;
            const key = fieldEl.dataset.key;

            if (!key) return;

            // Skip subfields inside the repeater clone/template row. ACF clones
            // this hidden row when the user adds a new row — if we inject our
            // DOM here, the clone will have trigger buttons without event
            // listeners, and the append handler will skip re-injection.
            if (fieldEl.closest('.acf-clone')) return;

            // Use DOM-based checks instead of injectedFields Set, because
            // repeater subfields share the same data-key across all rows.

            if (type === 'text') {
                const input = fieldEl.querySelector('input[type="text"]');
                if (input && !input.closest('.nwai-input-row')) {
                    this.injectTrigger(input, key, 'text');
                }
            }

            if (type === 'textarea') {
                const textarea = fieldEl.querySelector('textarea');
                if (textarea && !textarea.closest('.nwai-input-row')) {
                    this.injectTrigger(textarea, key, 'textarea');
                }
            }

            if (type === 'wysiwyg') {
                const wrap = fieldEl.querySelector('.wp-editor-wrap');
                if (!wrap) return;

                // Check if already injected via DOM.
                if (wrap.parentNode.querySelector('.nwai-wysiwyg-wrapper')) return;

                // Find the editor textarea to get the TinyMCE editor ID.
                const textarea = wrap.querySelector('textarea.wp-editor-area');
                if (!textarea) return;

                this.injectWysiwygPanel(wrap, textarea.id, key);
            }

            // Repeater / group / flexible content: their subfields are .acf-field
            // elements nested inside, which are already picked up by detectFields
            // querying .acf-field on the scope. ACF's 'append' action also fires
            // for newly added repeater rows, so dynamic rows are handled.
        }

        /**
         * Inject a compact AI trigger beside a text/textarea field.
         *
         * Creates a flex row wrapping the original input + trigger icon button.
         * The expandable panel sits below that row as a sibling.
         */
        injectTrigger(targetEl, fieldId, fieldType) {
            if (!targetEl || targetEl.closest('.nwai-input-row')) return;

            // 1. Create flex row: [input] [trigger button].
            const inputRow = document.createElement('div');
            inputRow.className = 'nwai-input-row';

            targetEl.parentNode.insertBefore(inputRow, targetEl);
            inputRow.appendChild(targetEl);

            // 2. Compact trigger button (sparkle icon).
            const trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.className = 'nwai-trigger';
            trigger.setAttribute('aria-label', i18n.aiAssistant);
            trigger.setAttribute('aria-expanded', 'false');
            trigger.title = i18n.aiAssistant;
            trigger.innerHTML = icon('sparkles');
            inputRow.appendChild(trigger);

            // 3. Expandable panel (sibling after the input row).
            const panelWrapper = document.createElement('div');
            panelWrapper.className = 'nwai-wrapper';
            panelWrapper.dataset.fieldId = fieldId;
            panelWrapper.dataset.fieldType = fieldType;
            panelWrapper.innerHTML = this.renderPanel();
            inputRow.parentNode.insertBefore(panelWrapper, inputRow.nextSibling);

            // 4. Bind events.
            this.bindEvents(trigger, panelWrapper, targetEl, fieldId, fieldType);
        }

        /**
         * Inject a WYSIWYG-specific side panel below the editor toolbar.
         * Uses a toolbar button to toggle the panel.
         */
        injectWysiwygPanel(editorWrap, editorId, fieldId) {
            if (!editorWrap || editorWrap.parentNode.querySelector('.nwai-wysiwyg-wrapper')) return;

            // 1. Add toolbar trigger button.
            const toolbarRow = editorWrap.querySelector('.mce-toolbar-grp, .wp-editor-tabs');
            const trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.className = 'nwai-wysiwyg-trigger';
            trigger.setAttribute('aria-label', i18n.aiAssistant);
            trigger.setAttribute('aria-expanded', 'false');
            trigger.title = i18n.aiAssistant;
            trigger.innerHTML = icon('sparkles') + ' <span class="nwai-wysiwyg-trigger-label">AI</span>';

            if (toolbarRow) {
                toolbarRow.style.position = 'relative';
                toolbarRow.appendChild(trigger);
            } else {
                editorWrap.insertBefore(trigger, editorWrap.firstChild);
            }

            // 2. Panel wrapper — placed after the editor wrap.
            const panelWrapper = document.createElement('div');
            panelWrapper.className = 'nwai-wrapper nwai-wysiwyg-wrapper';
            panelWrapper.dataset.fieldId = fieldId;
            panelWrapper.dataset.fieldType = 'wysiwyg';
            panelWrapper.dataset.editorId = editorId;
            panelWrapper.innerHTML = this.renderPanel();
            editorWrap.parentNode.insertBefore(panelWrapper, editorWrap.nextSibling);

            // 3. Create a virtual target object for event binding.
            const virtualTarget = {
                _editorId: editorId,
                get value() {
                    return getEditorContent(editorId);
                },
                set value(val) {
                    setEditorContent(editorId, val);
                },
                dispatchEvent() {},
                addEventListener(event, handler) {
                    // Listen for TinyMCE changes.
                    const check = () => {
                        const editor = window.tinymce?.get(editorId);
                        if (editor) {
                            editor.on('keyup change', handler);
                        } else {
                            const textarea = document.getElementById(editorId);
                            if (textarea) textarea.addEventListener('input', handler);
                        }
                    };
                    // TinyMCE may not be initialised yet.
                    if (window.tinymce?.get(editorId)) {
                        check();
                    } else {
                        setTimeout(check, 1000);
                    }
                },
                style: {},
            };

            // 4. Bind events (reuse common logic).
            this.bindEvents(trigger, panelWrapper, virtualTarget, fieldId, 'wysiwyg');
        }

        /**
         * Render the guidance row with a tips trigger button.
         */
        renderGuidanceRow(rows = 2, label = null, placeholder = null) {
            const guidanceLabel = label || i18n.guidance.replace('...', '');
            const guidancePlaceholder = placeholder || i18n.guidance;

            return `
                <div class="nwai-guidance-row">
                    <div class="nwai-guidance-label-row">
                        <label>${guidanceLabel}</label>
                        <button type="button" class="nwai-tips-toggle">${i18n.tipsToggle}</button>
                    </div>
                    <textarea class="nwai-guidance-input" rows="${rows}" placeholder="${guidancePlaceholder}"></textarea>
                </div>
            `;
        }

        /**
         * Create the shared tips panel once, appended to <body>.
         */
        ensureTipsPanel() {
            if (document.getElementById('nwai-tips-panel')) return;

            const tips = [i18n.tipSpecific, i18n.tipContext, i18n.tipTone, i18n.tipFormat, i18n.tipIterate];
            const tipsHtml = tips.map(t => `<li>${t}</li>`).join('');
            const examples = [i18n.tipExample1, i18n.tipExample2, i18n.tipExample3];
            const examplesHtml = examples.map(e => `<li>${e}</li>`).join('');

            const panel = document.createElement('div');
            panel.id = 'nwai-tips-panel';
            panel.className = 'nwai-tips-panel';
            panel.innerHTML = `
                <div class="nwai-tips-panel-inner">
                    <ul class="nwai-tips-list">${tipsHtml}</ul>
                    <div class="nwai-tips-examples">
                        <span class="nwai-tips-examples-label">${i18n.tipExamplesLabel}</span>
                        <ul class="nwai-tips-examples-list">${examplesHtml}</ul>
                    </div>
                </div>
            `;
            document.body.appendChild(panel);

            // Close when clicking outside.
            document.addEventListener('click', (e) => {
                if (!panel.contains(e.target) && !e.target.classList.contains('nwai-tips-toggle')) {
                    panel.classList.remove('nwai-tips-visible');
                    document.querySelectorAll('.nwai-tips-toggle.nwai-tips-open').forEach(t => t.classList.remove('nwai-tips-open'));
                }
            });
        }

        /**
         * Bind the tips toggle — positions the shared panel near the clicked trigger.
         */
        bindTipsToggle(wrapper) {
            const toggle = wrapper.querySelector('.nwai-tips-toggle');
            if (!toggle) return;

            this.ensureTipsPanel();
            const panel = document.getElementById('nwai-tips-panel');

            toggle.addEventListener('click', (e) => {
                e.stopPropagation();
                const isOpen = panel.classList.contains('nwai-tips-visible');

                // Close any other open toggle.
                document.querySelectorAll('.nwai-tips-toggle.nwai-tips-open').forEach(t => t.classList.remove('nwai-tips-open'));

                if (isOpen) {
                    panel.classList.remove('nwai-tips-visible');
                    return;
                }

                // Position below the toggle.
                const rect = toggle.getBoundingClientRect();
                panel.style.top = (rect.bottom + window.scrollY + 4) + 'px';
                panel.style.left = Math.max(8, rect.right + window.scrollX - 320) + 'px';

                panel.classList.add('nwai-tips-visible');
                toggle.classList.add('nwai-tips-open');
            });
        }

        /**
         * Render the expandable panel HTML.
         */
        renderPanel() {
            let langToggle = '';
            if (this.hasMultipleLanguages) {
                const langBtns = Object.entries(languages)
                    .map(([code, label]) =>
                        `<button type="button" class="nwai-lang-btn ${code === this.language ? 'nwai-lang-active' : ''}" data-lang="${code}">${label}</button>`
                    )
                    .join('');
                langToggle = `<div class="nwai-lang-toggle">${langBtns}</div>`;
            }

            return `
                <div class="nwai-panel">
                  <div class="nwai-panel-inner">
                    ${this.renderGuidanceRow(2)}
                    <div class="nwai-actions">
                        <button type="button" class="nwai-btn nwai-btn-primary nwai-btn-generate" data-mode="generate">
                            ${icon('penLine')} ${i18n.generate}
                        </button>
                        <button type="button" class="nwai-btn nwai-btn-improve" data-mode="improve">
                            ${icon('refreshCw')} ${i18n.improve}
                        </button>
                        ${langToggle}
                    </div>
                    <div class="nwai-loading">
                        <div class="nwai-spinner"></div>
                        <span>${i18n.generating}</span>
                        <span class="nwai-loading-dots"><span></span><span></span><span></span></span>
                    </div>
                    <div class="nwai-error"></div>
                    <div class="nwai-suggestion">
                        <div class="nwai-suggestion-label">${i18n.suggestion}</div>
                        <div class="nwai-suggestion-text"></div>
                        <div class="nwai-suggestion-actions">
                            <button type="button" class="nwai-btn nwai-btn-success nwai-btn-accept">${icon('check')} ${i18n.accept}</button>
                            <button type="button" class="nwai-btn nwai-btn-clear">${icon('x')} ${i18n.clear}</button>
                            <button type="button" class="nwai-btn nwai-btn-retry" data-mode="retry">${icon('refreshCw')} ${i18n.retry}</button>
                            <button type="button" class="nwai-btn nwai-btn-shorter" data-mode="shorter">${icon('minus')} ${i18n.shorter}</button>
                            <button type="button" class="nwai-btn nwai-btn-longer" data-mode="longer">${icon('plus')} ${i18n.longer}</button>
                        </div>
                        <div class="nwai-provider-badge"></div>
                    </div>
                  </div>
                </div>
            `;
        }

        /**
         * Bind all events for trigger + panel.
         */
        bindEvents(trigger, wrapper, targetEl, fieldId, fieldType) {
            const panel = wrapper.querySelector('.nwai-panel');
            const guidanceInput = wrapper.querySelector('.nwai-guidance-input');

            // Tips toggle.
            this.bindTipsToggle(wrapper);

            // Toggle panel on trigger click.
            trigger.addEventListener('click', (e) => {
                e.preventDefault();
                const isOpen = panel.classList.contains('nwai-panel-open');
                panel.classList.toggle('nwai-panel-open');
                trigger.classList.toggle('nwai-trigger-active');
                trigger.setAttribute('aria-expanded', !isOpen);

                if (!isOpen) {
                    guidanceInput.focus();
                }
            });

            // Language toggle.
            wrapper.querySelectorAll('.nwai-lang-btn').forEach((btn) => {
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const lang = btn.dataset.lang;
                    this.language = lang;
                    document.querySelectorAll('.nwai-lang-btn').forEach((b) => {
                        b.classList.toggle('nwai-lang-active', b.dataset.lang === lang);
                    });
                });
            });

            // Generate / Improve buttons.
            wrapper.querySelectorAll('.nwai-btn-generate, .nwai-btn-improve').forEach((btn) => {
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    this.requestGeneration(wrapper, targetEl, fieldId, btn.dataset.mode, null, fieldType);
                });
            });

            // Retry button.
            wrapper.querySelector('.nwai-btn-retry')?.addEventListener('click', (e) => {
                e.stopPropagation();
                const lastMode = wrapper.dataset.lastMode || 'generate';
                this.requestGeneration(wrapper, targetEl, fieldId, lastMode, null, fieldType);
            });

            // Shorter / Longer buttons.
            wrapper.querySelectorAll('.nwai-btn-shorter, .nwai-btn-longer').forEach((btn) => {
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const suggestionEl = wrapper.querySelector('.nwai-suggestion-text');
                    const currentText = suggestionEl.textContent.trim();
                    this.requestGeneration(wrapper, targetEl, fieldId, btn.dataset.mode, currentText, fieldType);
                });
            });

            // Accept button — copy to field, then close panel.
            wrapper.querySelector('.nwai-btn-accept')?.addEventListener('click', (e) => {
                e.stopPropagation();
                const suggestionEl = wrapper.querySelector('.nwai-suggestion-text');
                this.acceptSuggestion(targetEl, suggestionEl.textContent.trim(), fieldType);

                // Reset suggestion state.
                wrapper.querySelector('.nwai-suggestion').classList.remove('nwai-has-suggestion');
                suggestionEl.textContent = '';
                wrapper.querySelector('.nwai-provider-badge').textContent = '';

                // Close the panel.
                panel.classList.remove('nwai-panel-open');
                trigger.classList.remove('nwai-trigger-active');
                trigger.setAttribute('aria-expanded', 'false');
            });

            // Clear button.
            wrapper.querySelector('.nwai-btn-clear')?.addEventListener('click', (e) => {
                e.stopPropagation();
                wrapper.querySelector('.nwai-suggestion').classList.remove('nwai-has-suggestion');
                wrapper.querySelector('.nwai-suggestion-text').textContent = '';
                wrapper.querySelector('.nwai-provider-badge').textContent = '';
            });

            // Update Generate/Improve visibility based on field content.
            this.updateButtonVisibility(wrapper, targetEl, fieldType);
            targetEl.addEventListener('input', () => {
                this.updateButtonVisibility(wrapper, targetEl, fieldType);
            });
        }

        /**
         * Show Generate when field is empty, Improve when it has content.
         */
        updateButtonVisibility(wrapper, targetEl, fieldType) {
            const content = (fieldType === 'wysiwyg' && targetEl._editorId)
                ? getEditorContent(targetEl._editorId)
                : (targetEl.value || '');
            const hasContent = content.trim().length > 0;
            const generateBtn = wrapper.querySelector('.nwai-btn-generate');
            const improveBtn = wrapper.querySelector('.nwai-btn-improve');

            if (generateBtn) generateBtn.style.display = hasContent ? 'none' : '';
            if (improveBtn) improveBtn.style.display = hasContent ? '' : 'none';
        }

        /**
         * Show an error in the panel.
         */
        showError(wrapper, msg) {
            const errorEl = wrapper.querySelector('.nwai-error');
            errorEl.textContent = msg;
            errorEl.classList.remove('nwai-has-error');
            // Force reflow so animation replays.
            void errorEl.offsetWidth;
            errorEl.classList.add('nwai-has-error');
        }

        /**
         * Send a generation request to the server.
         */
        async requestGeneration(wrapper, targetEl, fieldId, mode, overrideText = null, fieldType = 'text') {
            const loadingEl = wrapper.querySelector('.nwai-loading');
            const errorEl = wrapper.querySelector('.nwai-error');
            const suggestionEl = wrapper.querySelector('.nwai-suggestion');
            const suggestionText = wrapper.querySelector('.nwai-suggestion-text');
            const providerBadge = wrapper.querySelector('.nwai-provider-badge');
            const guidanceInput = wrapper.querySelector('.nwai-guidance-input');

            let existingText;
            if (overrideText != null) {
                existingText = overrideText;
            } else if (fieldType === 'wysiwyg' && targetEl._editorId) {
                existingText = getEditorHtml(targetEl._editorId);
            } else {
                existingText = targetEl.value || '';
            }

            const guidance = guidanceInput.value.trim();

            // Validate: improve/shorter/longer require existing text.
            if (['improve', 'shorter', 'longer'].includes(mode) && !existingText.trim()) {
                this.showError(wrapper, i18n.needsContent || 'This field needs content before it can be improved.');
                return;
            }

            // Guard: truncate very long text to prevent oversized requests.
            const MAX_CHARS = 50000;
            if (existingText.length > MAX_CHARS) {
                existingText = existingText.substring(0, MAX_CHARS);
            }

            wrapper.dataset.lastMode = mode;

            // UI state: loading.
            loadingEl.classList.add('nwai-is-loading');
            errorEl.classList.remove('nwai-has-error');
            suggestionEl.classList.remove('nwai-has-suggestion');
            wrapper.querySelectorAll('.nwai-btn').forEach((b) => b.disabled = true);

            // Abort controller with 60-second timeout.
            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 60000);

            try {
                const formData = new FormData();
                formData.append('action', '9w_ai_generate');
                formData.append('nonce', nonce);
                formData.append('post_id', postId);
                formData.append('field_id', fieldId);
                formData.append('existing_text', existingText);
                formData.append('guidance', guidance);
                formData.append('language', this.language);
                formData.append('mode', mode);

                // Include sibling field values from the same repeater row.
                const rowContext = this.collectRowContext(targetEl, fieldId);
                if (rowContext) {
                    formData.append('row_context', rowContext);

                    // Include other rows in the repeater for overlap avoidance.
                    const siblingRows = this.collectRepeaterSiblings(targetEl);
                    if (siblingRows) {
                        formData.append('repeater_siblings', siblingRows);
                    }
                }

                const response = await fetch(ajaxUrl, {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin',
                    signal: controller.signal,
                });

                clearTimeout(timeoutId);

                const result = await response.json();

                if (result.success && result.data?.text) {
                    suggestionText.textContent = result.data.text;
                    suggestionText.contentEditable = 'false';
                    suggestionEl.classList.remove('nwai-has-suggestion');
                    void suggestionEl.offsetWidth;
                    suggestionEl.classList.add('nwai-has-suggestion');

                    if (result.data.provider) {
                        providerBadge.textContent = `via ${result.data.provider}`;
                    }
                } else {
                    const msg = result.data?.message || i18n.error;
                    this.showError(wrapper, msg);
                }
            } catch (err) {
                clearTimeout(timeoutId);
                if (err.name === 'AbortError') {
                    this.showError(wrapper, i18n.timeout || 'Request timed out. Please try again.');
                } else {
                    this.showError(wrapper, i18n.networkError || 'Network error. Check your connection and try again.');
                }
                console.error('9W AI Assistant error:', err);
            } finally {
                loadingEl.classList.remove('nwai-is-loading');
                wrapper.querySelectorAll('.nwai-btn').forEach((b) => b.disabled = false);
            }
        }

        /**
         * Accept a suggestion — copy it into the target field.
         */
        acceptSuggestion(targetEl, text, fieldType) {
            if (fieldType === 'wysiwyg' && targetEl._editorId) {
                // Convert plain text to basic HTML paragraphs.
                const html = text.split(/\n\n+/).map(p => `<p>${p.replace(/\n/g, '<br>')}</p>`).join('\n');
                setEditorContent(targetEl._editorId, html);
            } else {
                targetEl.value = text;
                targetEl.dispatchEvent(new Event('input', { bubbles: true }));
                targetEl.dispatchEvent(new Event('change', { bubbles: true }));

                // Animated highlight via CSS class.
                targetEl.classList.remove('nwai-accepted');
                void targetEl.offsetWidth;
                targetEl.classList.add('nwai-accepted');
                targetEl.addEventListener('animationend', () => {
                    targetEl.classList.remove('nwai-accepted');
                }, { once: true });
            }
        }

        /* ═══════════════════════════════════════
           Bulk Repeater Fill
           ═══════════════════════════════════════ */

        /**
         * Process an ACF repeater field — inject "AI Fill Rows" button.
         */
        processRepeaterField(repeaterEl) {
            const repeaterKey = repeaterEl.dataset.key;
            if (!repeaterKey || this.injectedRepeaters.has(repeaterKey)) return;

            // Quick check: does this repeater have text-compatible subfields?
            const hasTextSubfields = this.repeaterHasTextSubfields(repeaterEl);
            if (!hasTextSubfields) return;

            // Find the .acf-actions container (where "Add Row" lives).
            const repeaterInner = repeaterEl.querySelector('.acf-repeater');
            if (!repeaterInner) return;
            const actionsEl = repeaterInner.querySelector(':scope > .acf-actions');
            if (!actionsEl) return;

            this.injectedRepeaters.add(repeaterKey);
            this.injectBulkFillButton(repeaterEl, repeaterKey, actionsEl);
        }

        /**
         * Check if a repeater has at least one text-compatible subfield.
         */
        repeaterHasTextSubfields(repeaterEl) {
            const textTypes = ['text', 'textarea', 'wysiwyg'];

            // Table layout: check <thead> headers.
            const headers = repeaterEl.querySelectorAll('.acf-th[data-type]');
            if (headers.length > 0) {
                return Array.from(headers).some(th => textTypes.includes(th.dataset.type));
            }

            // Block layout fallback: check first row's subfields.
            const firstRow = repeaterEl.querySelector('.acf-row:not(.acf-clone)');
            if (firstRow) {
                const subfields = firstRow.querySelectorAll(':scope > .acf-field[data-type]');
                return Array.from(subfields).some(f => textTypes.includes(f.dataset.type));
            }

            return false;
        }

        /**
         * Inject the "AI Fill Rows" button and panel into a repeater field.
         */
        injectBulkFillButton(repeaterEl, repeaterKey, actionsEl) {
            // 1. Create the trigger button.
            const bulkBtn = document.createElement('button');
            bulkBtn.type = 'button';
            bulkBtn.className = 'nwai-bulk-trigger';
            bulkBtn.innerHTML = icon('sparkles') + ' <span>' + (i18n.bulkFillRows || 'AI Fill Rows') + '</span>';

            // 2. Row count tracking — disable button when no rows.
            const getRowCount = () => {
                return repeaterEl.querySelectorAll('.acf-row:not(.acf-clone)').length;
            };

            const updateBulkState = () => {
                const count = getRowCount();
                bulkBtn.disabled = count === 0;
                bulkBtn.title = count === 0
                    ? (i18n.bulkNoRows || 'Add rows first, then fill with AI.')
                    : (i18n.bulkFillRows || 'AI Fill Rows');
            };

            updateBulkState();

            // Listen for ACF row add/remove.
            if (window.acf) {
                window.acf.addAction('append', updateBulkState);
                window.acf.addAction('remove', updateBulkState);
            }

            // 3. Insert button into the actions row.
            actionsEl.appendChild(bulkBtn);

            // 4. Create panel wrapper below actions.
            const panelWrapper = document.createElement('div');
            panelWrapper.className = 'nwai-wrapper nwai-bulk-wrapper';
            panelWrapper.dataset.repeaterKey = repeaterKey;
            panelWrapper.innerHTML = this.renderBulkPanel();
            actionsEl.parentNode.insertBefore(panelWrapper, actionsEl.nextSibling);

            // 5. Bind events.
            this.bindBulkEvents(bulkBtn, panelWrapper, repeaterEl, repeaterKey, getRowCount);
        }

        /**
         * Render the bulk fill panel HTML.
         */
        renderBulkPanel() {
            let langToggle = '';
            if (this.hasMultipleLanguages) {
                const langBtns = Object.entries(languages)
                    .map(([code, label]) =>
                        `<button type="button" class="nwai-lang-btn ${code === this.language ? 'nwai-lang-active' : ''}" data-lang="${code}">${label}</button>`
                    )
                    .join('');
                langToggle = `<div class="nwai-lang-toggle">${langBtns}</div>`;
            }

            return `
                <div class="nwai-panel nwai-bulk-panel">
                  <div class="nwai-panel-inner">
                    <div class="nwai-bulk-info">
                        <span class="nwai-bulk-row-count"></span>
                    </div>
                    ${this.renderGuidanceRow(3, i18n.bulkGuidanceLabel || 'Describe what content to generate', i18n.bulkGuidancePlaceholder || 'e.g. 7 gym equipment items with name, short description and price')}
                    <div class="nwai-actions">
                        <button type="button" class="nwai-btn nwai-btn-primary nwai-btn-bulk-generate">
                            ${icon('sparkles')} ${i18n.bulkGenerate || 'Generate All'}
                        </button>
                        ${langToggle}
                    </div>
                    <div class="nwai-loading">
                        <div class="nwai-spinner"></div>
                        <span>${i18n.bulkGenerating || 'Generating content for all rows'}</span>
                        <span class="nwai-loading-dots"><span></span><span></span><span></span></span>
                    </div>
                    <div class="nwai-error"></div>
                    <div class="nwai-bulk-preview">
                        <div class="nwai-suggestion-label">${i18n.bulkPreviewLabel || 'Preview:'}</div>
                        <div class="nwai-bulk-preview-content"></div>
                        <div class="nwai-suggestion-actions">
                            <button type="button" class="nwai-btn nwai-btn-success nwai-btn-bulk-accept">${icon('check')} ${i18n.bulkAcceptAll || 'Apply to All Rows'}</button>
                            <button type="button" class="nwai-btn nwai-btn-bulk-cancel">${icon('x')} ${i18n.cancel || 'Cancel'}</button>
                            <button type="button" class="nwai-btn nwai-btn-bulk-retry">${icon('refreshCw')} ${i18n.retry || 'Retry'}</button>
                        </div>
                        <div class="nwai-provider-badge"></div>
                    </div>
                  </div>
                </div>
            `;
        }

        /**
         * Bind events for the bulk fill panel.
         */
        bindBulkEvents(bulkBtn, wrapper, repeaterEl, repeaterKey, getRowCount) {
            const panel = wrapper.querySelector('.nwai-panel');
            const guidanceInput = wrapper.querySelector('.nwai-guidance-input');
            const rowCountEl = wrapper.querySelector('.nwai-bulk-row-count');

            // Tips toggle.
            this.bindTipsToggle(wrapper);

            // Toggle panel.
            bulkBtn.addEventListener('click', (e) => {
                e.preventDefault();
                const isOpen = panel.classList.contains('nwai-panel-open');
                panel.classList.toggle('nwai-panel-open');
                bulkBtn.classList.toggle('nwai-trigger-active');

                if (!isOpen) {
                    // Update row count info on open.
                    const count = getRowCount();
                    rowCountEl.textContent = count + ' ' + (i18n.bulkRowsInfo || 'rows to fill');
                    guidanceInput.focus();
                }
            });

            // Language toggle.
            wrapper.querySelectorAll('.nwai-lang-btn').forEach((btn) => {
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const lang = btn.dataset.lang;
                    this.language = lang;
                    document.querySelectorAll('.nwai-lang-btn').forEach((b) => {
                        b.classList.toggle('nwai-lang-active', b.dataset.lang === lang);
                    });
                });
            });

            // Generate All button.
            wrapper.querySelector('.nwai-btn-bulk-generate')?.addEventListener('click', (e) => {
                e.stopPropagation();
                this.requestBulkGeneration(wrapper, repeaterEl, repeaterKey);
            });

            // Accept All button.
            wrapper.querySelector('.nwai-btn-bulk-accept')?.addEventListener('click', (e) => {
                e.stopPropagation();
                if (wrapper._bulkData && wrapper._bulkSubfields) {
                    this.applyBulkContent(repeaterEl, wrapper._bulkData, wrapper._bulkSubfields);
                    // Close preview.
                    wrapper.querySelector('.nwai-bulk-preview').classList.remove('nwai-has-suggestion');
                    panel.classList.remove('nwai-panel-open');
                    bulkBtn.classList.remove('nwai-trigger-active');
                }
            });

            // Cancel button.
            wrapper.querySelector('.nwai-btn-bulk-cancel')?.addEventListener('click', (e) => {
                e.stopPropagation();
                wrapper.querySelector('.nwai-bulk-preview').classList.remove('nwai-has-suggestion');
                wrapper.querySelector('.nwai-bulk-preview-content').innerHTML = '';
                wrapper.querySelector('.nwai-provider-badge').textContent = '';
                wrapper._bulkData = null;
                wrapper._bulkSubfields = null;
            });

            // Retry button.
            wrapper.querySelector('.nwai-btn-bulk-retry')?.addEventListener('click', (e) => {
                e.stopPropagation();
                this.requestBulkGeneration(wrapper, repeaterEl, repeaterKey);
            });
        }

        /**
         * Send a bulk generation request.
         */
        async requestBulkGeneration(wrapper, repeaterEl, repeaterKey) {
            const loadingEl = wrapper.querySelector('.nwai-loading');
            const errorEl = wrapper.querySelector('.nwai-error');
            const previewEl = wrapper.querySelector('.nwai-bulk-preview');
            const providerBadge = wrapper.querySelector('.nwai-provider-badge');
            const guidanceInput = wrapper.querySelector('.nwai-guidance-input');

            const rowCount = repeaterEl.querySelectorAll('.acf-row:not(.acf-clone)').length;
            if (rowCount === 0) {
                this.showError(wrapper, i18n.bulkNoRows || 'Add rows first, then fill with AI.');
                return;
            }

            const guidance = guidanceInput.value.trim();

            // UI state: loading.
            loadingEl.classList.add('nwai-is-loading');
            errorEl.classList.remove('nwai-has-error');
            previewEl.classList.remove('nwai-has-suggestion');
            wrapper.querySelectorAll('.nwai-btn').forEach((b) => b.disabled = true);

            // 90-second timeout for bulk operations.
            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 90000);

            try {
                const formData = new FormData();
                formData.append('action', '9w_ai_bulk_generate');
                formData.append('nonce', nonce);
                formData.append('post_id', postId);
                formData.append('repeater_key', repeaterKey);
                formData.append('row_count', rowCount);
                formData.append('guidance', guidance);
                formData.append('language', this.language);

                const response = await fetch(ajaxUrl, {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin',
                    signal: controller.signal,
                });

                clearTimeout(timeoutId);

                const result = await response.json();

                if (result.success && result.data?.rows && result.data?.subfields) {
                    wrapper._bulkData = result.data.rows;
                    wrapper._bulkSubfields = result.data.subfields;
                    this.showBulkPreview(wrapper, result.data.rows, result.data.subfields);

                    if (result.data.provider) {
                        providerBadge.textContent = `via ${result.data.provider}`;
                    }
                } else {
                    const msg = result.data?.message || i18n.error;
                    this.showError(wrapper, msg);
                }
            } catch (err) {
                clearTimeout(timeoutId);
                if (err.name === 'AbortError') {
                    this.showError(wrapper, i18n.timeout || 'Request timed out. Please try again.');
                } else {
                    this.showError(wrapper, i18n.networkError || 'Network error. Check your connection and try again.');
                }
                console.error('9W AI Assistant bulk error:', err);
            } finally {
                loadingEl.classList.remove('nwai-is-loading');
                wrapper.querySelectorAll('.nwai-btn').forEach((b) => b.disabled = false);
            }
        }

        /**
         * Build a preview of the generated bulk content.
         */
        showBulkPreview(wrapper, rows, subfields) {
            const previewContainer = wrapper.querySelector('.nwai-bulk-preview-content');
            previewContainer.innerHTML = '';

            rows.forEach((row, index) => {
                const rowDiv = document.createElement('div');
                rowDiv.className = 'nwai-bulk-preview-row';

                let rowHtml = `<div class="nwai-bulk-preview-row-header">Row ${index + 1}</div>`;
                subfields.forEach(sf => {
                    const value = row[sf.key] || '';
                    const truncated = value.length > 120 ? value.substring(0, 120) + '...' : value;
                    rowHtml += `<div class="nwai-bulk-preview-field">
                        <span class="nwai-bulk-preview-label">${this.escapeHtml(sf.label)}:</span>
                        <span class="nwai-bulk-preview-value">${this.escapeHtml(truncated)}</span>
                    </div>`;
                });

                rowDiv.innerHTML = rowHtml;
                previewContainer.appendChild(rowDiv);
            });

            const previewEl = wrapper.querySelector('.nwai-bulk-preview');
            previewEl.classList.remove('nwai-has-suggestion');
            void previewEl.offsetWidth;
            previewEl.classList.add('nwai-has-suggestion');
        }

        /**
         * Distribute generated content to repeater row fields.
         */
        applyBulkContent(repeaterEl, rows, subfields) {
            const domRows = repeaterEl.querySelectorAll('.acf-row:not(.acf-clone)');
            const rowsToFill = Math.min(domRows.length, rows.length);

            for (let i = 0; i < rowsToFill; i++) {
                const rowEl = domRows[i];
                const rowData = rows[i];

                subfields.forEach(sf => {
                    const value = rowData[sf.key];
                    if (value === undefined || value === null || value === '') return;

                    const fieldEl = rowEl.querySelector(`.acf-field[data-key="${sf.key}"]`);
                    if (!fieldEl) return;

                    if (sf.type === 'text') {
                        const input = fieldEl.querySelector('input[type="text"]');
                        if (input) {
                            input.value = value;
                            input.dispatchEvent(new Event('input', { bubbles: true }));
                            input.dispatchEvent(new Event('change', { bubbles: true }));
                            input.classList.remove('nwai-accepted');
                            void input.offsetWidth;
                            input.classList.add('nwai-accepted');
                            input.addEventListener('animationend', () => input.classList.remove('nwai-accepted'), { once: true });
                        }
                    } else if (sf.type === 'textarea') {
                        const textarea = fieldEl.querySelector('textarea');
                        if (textarea) {
                            textarea.value = value;
                            textarea.dispatchEvent(new Event('input', { bubbles: true }));
                            textarea.dispatchEvent(new Event('change', { bubbles: true }));
                            textarea.classList.remove('nwai-accepted');
                            void textarea.offsetWidth;
                            textarea.classList.add('nwai-accepted');
                            textarea.addEventListener('animationend', () => textarea.classList.remove('nwai-accepted'), { once: true });
                        }
                    } else if (sf.type === 'wysiwyg') {
                        const textarea = fieldEl.querySelector('textarea.wp-editor-area');
                        if (textarea) {
                            const html = value.split(/\n\n+/).map(p => `<p>${p.replace(/\n/g, '<br>')}</p>`).join('\n');
                            setEditorContent(textarea.id, html);
                        }
                    }
                });
            }
        }

        /**
         * Collect sibling field values from the same repeater row.
         * Returns a JSON string of {field_key: value} pairs, or null.
         */
        collectRowContext(targetEl, currentFieldKey) {
            const el = targetEl._editorId
                ? document.getElementById(targetEl._editorId)
                : targetEl;
            if (!el) return null;

            const row = el.closest('.acf-row');
            if (!row || row.classList.contains('acf-clone')) return null;

            const siblings = {};
            row.querySelectorAll('.acf-field').forEach(fieldEl => {
                const key = fieldEl.dataset.key;
                const type = fieldEl.dataset.type;
                if (!key || key === currentFieldKey) return;

                let value = '';
                if (type === 'text') {
                    const input = fieldEl.querySelector('input[type="text"]');
                    value = input ? input.value.trim() : '';
                } else if (type === 'textarea') {
                    const ta = fieldEl.querySelector('textarea');
                    value = ta ? ta.value.trim() : '';
                } else if (type === 'wysiwyg') {
                    const ta = fieldEl.querySelector('textarea.wp-editor-area');
                    if (ta) value = getEditorContent(ta.id).trim();
                } else if (type === 'number') {
                    const input = fieldEl.querySelector('input[type="number"]');
                    value = input ? input.value.trim() : '';
                } else if (type === 'select') {
                    const select = fieldEl.querySelector('select');
                    if (select && select.selectedIndex >= 0) {
                        value = select.options[select.selectedIndex].text.trim();
                    }
                }

                if (value) {
                    siblings[key] = value;
                }
            });

            return Object.keys(siblings).length > 0 ? JSON.stringify(siblings) : null;
        }

        /**
         * Collect field values from OTHER rows in the same repeater.
         * Returns a JSON array of {field_key: value} objects (max 10 rows, values truncated).
         */
        collectRepeaterSiblings(targetEl) {
            const el = targetEl._editorId
                ? document.getElementById(targetEl._editorId)
                : targetEl;
            if (!el) return null;

            const currentRow = el.closest('.acf-row');
            if (!currentRow || currentRow.classList.contains('acf-clone')) return null;

            const repeater = currentRow.closest('.acf-repeater');
            if (!repeater) return null;

            const rows = [];
            repeater.querySelectorAll(':scope > .acf-table > tbody > .acf-row, :scope > .acf-fields > .acf-row').forEach(row => {
                if (row === currentRow || row.classList.contains('acf-clone')) return;
                if (rows.length >= 10) return;

                const rowData = {};
                row.querySelectorAll('.acf-field').forEach(fieldEl => {
                    const key = fieldEl.dataset.key;
                    const type = fieldEl.dataset.type;
                    if (!key) return;

                    let value = '';
                    if (type === 'text') {
                        const input = fieldEl.querySelector('input[type="text"]');
                        value = input ? input.value.trim() : '';
                    } else if (type === 'textarea') {
                        const ta = fieldEl.querySelector('textarea');
                        value = ta ? ta.value.trim() : '';
                    } else if (type === 'wysiwyg') {
                        const ta = fieldEl.querySelector('textarea.wp-editor-area');
                        if (ta) value = getEditorContent(ta.id).trim();
                    }

                    if (value) {
                        rowData[key] = value.length > 200 ? value.substring(0, 200) + '…' : value;
                    }
                });

                if (Object.keys(rowData).length > 0) {
                    rows.push(rowData);
                }
            });

            return rows.length > 0 ? JSON.stringify(rows) : null;
        }

        /**
         * Escape HTML for safe display in preview.
         */
        escapeHtml(str) {
            const div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }
    }

    // Boot.
    new WritingAssistant();
})();
