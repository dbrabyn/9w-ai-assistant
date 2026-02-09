# Changelog

All notable changes to this plugin will be documented in this file.

## 1.1.0 — 2026-02-09

### Repeater subfield generation
- Row-aware context: AI now sees the current row's sibling field values (e.g. the "Titre" when generating a "Description")
- Sibling row awareness: other rows in the same repeater are included in the prompt to prevent duplication and overlap
- Reduced page-level noise: repeater data no longer dumped as flat text into the page summary

### Gemini 2.5 Flash fix
- Disabled thinking tokens (`thinkingBudget: 0`) to prevent output truncation — thinking tokens were consuming the `maxOutputTokens` budget
- Increased default token limits (generate: 2048, shorter: 512, longer: 4096)

### UI improvements
- Accept button now closes the AI panel after applying the suggestion
- Removed the edit-suggestion button — users edit directly in the target field after accepting

---

## 1.0.0 — 2026-02-08

Initial release.

### Writing Assistant
- AI-powered text generation for text, textarea, and WYSIWYG fields
- ACF field support (including repeater bulk fill)
- TinyMCE side panel for long-form content
- Site profile and writing style configuration
- Style analyzer that learns from existing content
- Polylang multilingual support
- Built-in prompting tips

### Spell Checker
- Automated frontend crawler for spelling and grammar checks
- Dashboard widget with error reporting
- Custom dictionary management
- Scheduled and on-demand scans
- Per-post spell check on save

### Providers
- Google Gemini, OpenAI, Anthropic, Groq, Mistral, DeepSeek, OpenRouter
- Free-tier rotation with automatic fallback
- Bring-your-own-key support with encrypted storage
- Mock provider for development and testing
- Usage statistics tracking
