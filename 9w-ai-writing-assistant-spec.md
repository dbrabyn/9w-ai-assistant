# 9W AI Writing Assistant — WordPress Plugin Spec

## 1. Overview

**Plugin name:** 9W AI Writing Assistant
**Slug:** `9w-ai-assistant`
**Minimum WP:** 6.0
**PHP:** 8.0+
**Dependencies:** ACF Pro (optional but supported)

A private WordPress plugin providing two core features:

1. **AI Writing Assistant** — contextual text generation and improvement for all text-based fields in the Classic Editor
2. **Frontend Spell Checker** — automated crawling and spell/grammar checking of all public-facing pages with dashboard reporting

---

## 2. Architecture

### 2.1 File Structure

```
9w-ai-assistant/
├── 9w-ai-assistant.php              # Main plugin file, bootstrap
│
├── vendor/
│   └── plugin-update-checker/       # YahnisElsts/plugin-update-checker (bundled)
│
├── includes/
│   ├── class-plugin.php              # Core plugin singleton
│   ├── class-settings.php            # Settings page (WP Settings API)
│   ├── class-ai-provider.php         # AI provider abstraction layer
│   ├── class-ai-router.php           # Free-tier rotation logic
│   │
│   ├── providers/                    # Individual AI provider adapters
│   │   ├── class-provider-interface.php
│   │   ├── class-mock-provider.php   # Development/testing (no API key needed)
│   │   ├── class-gemini-provider.php
│   │   ├── class-groq-provider.php
│   │   ├── class-mistral-provider.php
│   │   ├── class-openai-provider.php
│   │   ├── class-anthropic-provider.php
│   │   ├── class-deepseek-provider.php
│   │   └── class-openrouter-provider.php
│   │
│   ├── site-profile/
│   │   ├── class-site-profile.php     # Site identity, audience, purpose
│   │   ├── class-style-analyzer.php   # Learns style from existing content
│   │   └── class-style-guide.php      # Compiles style rules for prompts
│   │
│   ├── writing-assistant/
│   │   ├── class-field-detector.php   # Detects field types + context
│   │   ├── class-context-builder.php  # Builds prompts from field/site context
│   │   └── class-ajax-handler.php     # AJAX endpoints
│   │
│   └── spell-checker/
│       ├── class-crawler.php          # Frontend page crawler
│       ├── class-spell-check.php      # Spell/grammar checking logic
│       ├── class-scheduler.php        # WP Cron scheduling + scan pacing
│       └── class-dashboard-widget.php # Dashboard widget + admin bar alert
│
├── assets/
│   ├── css/
│   │   └── admin.css                 # Admin styles (loaded on all admin pages)
│   └── js/
│       ├── writing-assistant.js      # Field UI injection + AJAX
│       └── spell-checker.js          # Dashboard widget + dictionary management
│
├── templates/
│   └── admin/
│       └── settings-page.php         # Settings page template (all tabs)
│
└── languages/
    ├── 9w-ai-assistant.pot           # Translation template
    ├── 9w-ai-assistant-fr_FR.po      # French translations (source)
    └── 9w-ai-assistant-fr_FR.mo      # French translations (compiled)
```

### 2.2 AI Provider Abstraction

```php
interface AI_Provider_Interface {
    public function get_name(): string;
    public function get_id(): string;
    public function is_available(): bool;           // Has valid key or free tier
    public function get_rate_limit_status(): array;  // Remaining calls, reset time
    public function generate_text( string $prompt, array $options = [] ): string;
    public function check_spelling( string $text, string $language ): array;
}
```

### 2.3 Free-Tier Rotation Strategy

The `AI_Router` class manages provider rotation:

```
Priority order (configurable in settings):
1. User's own API key (if configured) — always first
2. Free-tier providers, rotated by availability:
   - Gemini (Google)    — 15 RPM / 1M tokens/day free
   - Groq               — 30 RPM / 6000 RPD free (Llama/Mixtral)
   - Mistral            — free tier "Le Chat" API
   - OpenAI             — limited free credits for new accounts
   - Anthropic          — limited free tier via API
```

**Rotation logic:**

```php
class AI_Router {
    // Stored in wp_options: '9w_ai_provider_usage'
    // Tracks: { provider_id: { calls_today: int, last_call: timestamp, 
    //           daily_limit: int, minute_calls: [], is_rate_limited: bool } }
    
    public function get_available_provider(): AI_Provider_Interface {
        // 1. Check if user has own key configured → use that
        // 2. Loop through free providers in priority order
        // 3. Skip any that are rate-limited or erroring
        // 4. Return first available
        // 5. If none available, return error with "try again in X minutes"
    }
}
```

**Settings UI for providers:**

- Toggle each provider on/off
- Enter own API key per provider (optional)
- Drag to reorder priority
- Shows live status: ✅ Available (42/50 calls remaining) | ⚠️ Rate limited (resets in 12 min) | ❌ Disabled

---

## 3. Writing Assistant — Feature Spec

### 3.1 Supported Field Types

| Source | Field Types |
|--------|------------|
| **Native WP** | Post title, post content (TinyMCE), excerpt |
| **ACF Text** | `text`, `textarea`, `wysiwyg` |
| **ACF Nested** | Text subfields inside `repeater`, `group`, `flexible_content` |

Non-text fields (image, file, number, date, select, etc.) are ignored.

### 3.2 UI Design — Adaptive Per Field Type

The UI adapts based on available space and field type. The core principle: **the user must always see the original field and surrounding context.**

#### A) Short text fields (`text`, post title, ACF text)

**UI: Inline collapsed bar below the field**

```
┌─────────────────────────────────────────────────┐
│ Race Title  [ Tour du Mont-Blanc 2025         ] │  ← original field
├─────────────────────────────────────────────────┤
│ ✨ AI Assistant                            [▼] │  ← collapsed toggle bar
└─────────────────────────────────────────────────┘

Expanded:
┌─────────────────────────────────────────────────┐
│ Race Title  [ Tour du Mont-Blanc 2025         ] │
├─────────────────────────────────────────────────┤
│ ✨ AI Assistant                            [▲] │
│ ┌─────────────────────────────────────────────┐ │
│ │ Guidance: [                               ] │ │  ← free text input
│ │                                             │ │
│ │ [🔄 Improve] [📝 Generate] [FR|EN]        │ │  ← action buttons
│ │                                             │ │
│ │ Suggestion:                                 │ │
│ │ ┌─────────────────────────────────────────┐ │ │
│ │ │ Tour du Mont-Blanc Ultra Trail 2025     │ │ │  ← AI output
│ │ └─────────────────────────────────────────┘ │ │
│ │ [✅ Accept] [🔄 Retry] [✏️ Edit] [Shorter] │ │
│ └─────────────────────────────────────────────┘ │
└─────────────────────────────────────────────────┘
```

**Why collapsed bar:** Minimal visual noise, doesn't push content off screen, user always sees the field they're editing and the fields around it.

#### B) Textarea fields (ACF `textarea`, WP excerpt)

**UI: Same collapsed bar, but expanded panel is taller**

```
┌─────────────────────────────────────────────────┐
│ Race Description                                │
│ ┌─────────────────────────────────────────────┐ │
│ │ A thrilling mountain trail race through     │ │  ← original textarea
│ │ the Alps...                                 │ │
│ └─────────────────────────────────────────────┘ │
├─────────────────────────────────────────────────┤
│ ✨ AI Assistant                            [▲] │
│ ┌─────────────────────────────────────────────┐ │
│ │ Guidance: [ Write an exciting description  ]│ │
│ │           [ for trail runners             ]│ │
│ │                                             │ │
│ │ [🔄 Improve] [📝 Generate] [FR|EN]        │ │
│ │ [Shorter ◀] ●━━━━━━━━━━━━━○ [▶ Longer]    │ │  ← length slider
│ │                                             │ │
│ │ Suggestion:                                 │ │
│ │ ┌─────────────────────────────────────────┐ │ │
│ │ │ Discover the ultimate mountain trail    │ │ │
│ │ │ racing experience! The Tour du          │ │ │  ← taller output
│ │ │ Mont-Blanc takes you through...         │ │ │
│ │ └─────────────────────────────────────────┘ │ │
│ │ [✅ Accept] [🔄 Retry] [✏️ Edit]           │ │
│ └─────────────────────────────────────────────┘ │
└─────────────────────────────────────────────────┘
```

#### C) WYSIWYG fields (TinyMCE — WP content, ACF `wysiwyg`)

**UI: TinyMCE toolbar button + slide-over side panel**

For WYSIWYG, a side panel is better because:
- The editor is already large, a bar below pushes it off-screen
- Users may want to see their formatted content alongside the AI suggestion
- A toolbar button is the natural interaction point

```
┌───────────────────────────────────────────┬─────────────────────┐
│ Content                                   │ ✨ AI Assistant  [×]│
│ ┌─[B][I][U]...[✨ AI]─────────────────┐  │                     │
│ │                                      │  │ Language: [FR ▼]    │
│ │ <p>The race starts in Chamonix</p>   │  │                     │
│ │ <p>Runners will face...</p>          │  │ Guidance:            │
│ │                                      │  │ ┌─────────────────┐ │
│ │                                      │  │ │ Add details     │ │
│ │                                      │  │ │ about elevation  │ │
│ │                                      │  │ └─────────────────┘ │
│ │                                      │  │                     │
│ └──────────────────────────────────────┘  │ [🔄 Improve All]    │
│                                           │ [📝 Generate New]   │
│                                           │ [Shorter ◀━━━▶ More]│
│                                           │                     │
│                                           │ Suggestion:          │
│                                           │ ┌─────────────────┐ │
│                                           │ │ The race starts  │ │
│                                           │ │ in Chamonix at   │ │
│                                           │ │ 1,035m...        │ │
│                                           │ └─────────────────┘ │
│                                           │                     │
│                                           │ [✅ Accept][🔄 Retry]│
└───────────────────────────────────────────┴─────────────────────┘
```

The side panel slides in from the right, narrowing the editor. When dismissed, the editor returns to full width. The panel width is ~300px.

### 3.3 Context Building

The AI prompt is built automatically from surrounding context:

```php
class Context_Builder {

    public function build_prompt( $field_id, $post_id, $user_guidance = '' ): string {
        $context = [];
        
        // 1. Post-level context
        $context['post_type']  = get_post_type( $post_id );
        $context['post_title'] = get_the_title( $post_id );
        $context['post_status'] = get_post_status( $post_id );
        
        // 2. Field-level context (ACF)
        if ( $field_obj = $this->get_acf_field_object( $field_id ) ) {
            $context['field_label']       = $field_obj['label'];
            $context['field_instructions'] = $field_obj['instructions'] ?? '';
            $context['field_type']        = $field_obj['type'];
            $context['max_length']        = $field_obj['maxlength'] ?? null;
            $context['placeholder']       = $field_obj['placeholder'] ?? '';
            
            // Parent context (for repeater/group subfields)
            if ( $parent = $this->get_parent_context( $field_obj ) ) {
                $context['parent_label'] = $parent['label'];
                $context['parent_type']  = $parent['type'];
                $context['sibling_fields'] = $this->get_sibling_labels( $parent );
            }
        }
        
        // 3. Native WP field context
        if ( $this->is_native_field( $field_id ) ) {
            $context['field_label'] = $this->get_native_field_label( $field_id );
            // e.g., "Post Title", "Post Content", "Excerpt"
        }
        
        // 4. Existing content in the field
        $context['existing_content'] = $this->get_field_value( $field_id, $post_id );
        
        // 5. Other populated fields on the page (for topic context)
        $context['page_context'] = $this->get_populated_fields_summary( $post_id );
        
        // 6. User's free-text guidance
        $context['user_guidance'] = $user_guidance;
        
        // 7. Target language
        $context['language'] = $this->get_target_language( $post_id );
        
        return $this->compile_prompt( $context );
    }
}
```

**Compiled prompt example:**

```
You are a writing assistant for a trail running race organization website.

SITE IDENTITY:
- Type: Trail running event organizer
- Audience: Amateur and competitive trail runners aged 25-55, primarily 
  French-speaking, familiar with mountain sports terminology
- Purpose: Inform runners about races, inspire participation, convey the 
  beauty and challenge of mountain trail running
- Brand voice: Passionate, knowledgeable, welcoming but not dumbed-down. 
  Uses sport-specific terms naturally. Addresses readers directly ("vous").

WRITING STYLE:
- Tone: Enthusiastic and expert — like a seasoned trail runner talking 
  to fellow runners
- Formality: Semi-formal (not corporate, not slang)
- Sentence length: Mix of short punchy and medium. No long academic sentences.
- Vocabulary: Use trail running terminology freely (dénivelé, ravitaillement, 
  balisage, ITRA points). Avoid generic sports clichés.
- Perspective: Third person for race descriptions, second person ("vous") 
  for practical info
- Learned patterns from existing content: tends to open with a vivid 
  landscape description, follows with race logistics, closes with a 
  motivational call to action.

FIELD CONTEXT:
- Post type: Race (course)
- Post title: "Tour du Mont-Blanc 2025"
- Field: "Race Description" (textarea, max 500 chars)
- Field instructions: "Brief description for the race listing page"
- Other fields on this page: Race Date (2025-07-15), Location (Chamonix), 
  Distance (170km), Elevation Gain (10,000m)
- Language: French

User guidance: "Make it exciting for trail runners"

Existing text: "Une course de trail en montagne."

Task: Improve the existing text. Keep the same meaning but make it more 
engaging and professional. Write in the site's established voice and style.
Maintain the specified language. Respect the character limit if specified.
```

### 3.4 Site Profile & Writing Style

This is the system that teaches the AI *who this site is* and *how it should write*. It has three layers: manual site profile, manual style preferences, and learned style from existing content.

#### 3.4.1 Site Profile (Settings → Site Profile tab)

A guided questionnaire the user fills out once. Stored in `wp_options` as `9w_ai_site_profile`.

```
┌─ Site Profile ───────────────────────────────────────────────────────┐
│                                                                      │
│  These answers help the AI understand your website and write         │
│  content that fits naturally.                                        │
│                                                                      │
│  ABOUT YOUR SITE                                                     │
│  ┌────────────────────────────────────────────────────────────────┐  │
│  │ What does your site/organization do?                           │  │
│  │ ┌──────────────────────────────────────────────────────────┐   │  │
│  │ │ We organize trail running races in the French Alps.      │   │  │
│  │ │ Our main events are the Tour du Mont-Blanc and the       │   │  │
│  │ │ Trail des Aiguilles Rouges.                              │   │  │
│  │ └──────────────────────────────────────────────────────────┘   │  │
│  │                                                                │  │
│  │ Website type:                                                  │  │
│  │ (●) Event/race organizer    ( ) Sports team/club               │  │
│  │ ( ) News/magazine           ( ) E-commerce/shop                │  │
│  │ ( ) Portfolio/agency        ( ) Other: [____________]          │  │
│  │                                                                │  │
│  │ Industry/sport: [ Trail running          ▼ ]                   │  │
│  │                                                                │  │
│  │ Geographic focus: [ French Alps / Haute-Savoie     ]           │  │
│  └────────────────────────────────────────────────────────────────┘  │
│                                                                      │
│  YOUR AUDIENCE                                                       │
│  ┌────────────────────────────────────────────────────────────────┐  │
│  │ Who is your primary audience?                                  │  │
│  │ ┌──────────────────────────────────────────────────────────┐   │  │
│  │ │ Trail runners from beginner to elite level, mostly       │   │  │
│  │ │ French-speaking, aged 25-55. They know the sport.        │   │  │
│  │ └──────────────────────────────────────────────────────────┘   │  │
│  │                                                                │  │
│  │ Audience expertise level:                                      │  │
│  │ ( ) Beginners — explain everything                             │  │
│  │ (●) Knowledgeable — use domain terminology freely              │  │
│  │ ( ) Expert/professional — assume deep knowledge                │  │
│  │                                                                │  │
│  │ How should the site address readers?                           │  │
│  │ (●) "Vous" (formal French)    ( ) "Tu" (informal French)      │  │
│  │ ( ) "You" (English)           ( ) Third person / impersonal    │  │
│  └────────────────────────────────────────────────────────────────┘  │
│                                                                      │
│  DOMAIN TERMINOLOGY                                                  │
│  ┌────────────────────────────────────────────────────────────────┐  │
│  │ List key terms the AI should use naturally (one per line):     │  │
│  │ ┌──────────────────────────────────────────────────────────┐   │  │
│  │ │ dénivelé positif (D+)                                    │   │  │
│  │ │ ravitaillement                                           │   │  │
│  │ │ balisage                                                 │   │  │
│  │ │ ITRA points                                              │   │  │
│  │ │ barrière horaire                                         │   │  │
│  │ │ semi-autosuffisance                                      │   │  │
│  │ └──────────────────────────────────────────────────────────┘   │  │
│  │                                                                │  │
│  │ Terms to AVOID (clichés, competitor names, etc.):              │  │
│  │ ┌──────────────────────────────────────────────────────────┐   │  │
│  │ │ "challenge yourself" (overused)                          │   │  │
│  │ │ "push your limits" (cliché)                              │   │  │
│  │ └──────────────────────────────────────────────────────────┘   │  │
│  └────────────────────────────────────────────────────────────────┘  │
│                                                                      │
│  [Save Profile]                                                      │
└──────────────────────────────────────────────────────────────────────┘
```

**Data structure:**

```php
// wp_options key: '9w_ai_site_profile'
$site_profile = [
    'description'       => 'We organize trail running races in the French Alps...',
    'site_type'         => 'event_organizer', // enum
    'industry'          => 'Trail running',
    'geographic_focus'  => 'French Alps / Haute-Savoie',
    'audience_description' => 'Trail runners from beginner to elite...',
    'audience_expertise' => 'knowledgeable', // beginner|knowledgeable|expert
    'address_mode'      => 'vous', // vous|tu|you|third_person
    'domain_terms'      => ['dénivelé positif (D+)', 'ravitaillement', ...],
    'avoid_terms'       => ['challenge yourself', 'push your limits', ...],
];
```

#### 3.4.2 Writing Style Preferences (Settings → Writing Style tab)

Manual style controls that override or complement the learned style.

```
┌─ Writing Style ──────────────────────────────────────────────────────┐
│                                                                      │
│  TONE & VOICE                                                        │
│  ┌────────────────────────────────────────────────────────────────┐  │
│  │                                                                │  │
│  │  Formality:     Casual ○━━━━━━━━●━━━━━○ Formal                │  │
│  │  Enthusiasm:    Neutral ○━━━━━━━━━━●━━○ Very enthusiastic      │  │
│  │  Complexity:    Simple ○━━━━●━━━━━━━━━○ Sophisticated          │  │
│  │  Sentence length: Short ○━━━━━●━━━━━━━○ Long                  │  │
│  │                                                                │  │
│  └────────────────────────────────────────────────────────────────┘  │
│                                                                      │
│  CONTENT PATTERNS                                                    │
│  ┌────────────────────────────────────────────────────────────────┐  │
│  │  Default perspective:                                          │  │
│  │  [ ] First person (we/notre)                                   │  │
│  │  [✓] Second person (vous/votre)                                │  │
│  │  [✓] Third person for descriptions                             │  │
│  │                                                                │  │
│  │  Emoji usage:    ( ) Never  (●) Sparingly  ( ) Freely          │  │
│  │  Use exclamation marks:  (●) Yes  ( ) Rarely  ( ) Never        │  │
│  └────────────────────────────────────────────────────────────────┘  │
│                                                                      │
│  PER POST TYPE OVERRIDES                                             │
│  ┌────────────────────────────────────────────────────────────────┐  │
│  │  Race (course):    [Use default style ▼]                       │  │
│  │  Page:             [More formal ▼]                              │  │
│  │  News (actualité): [More casual ▼]                              │  │
│  │  Athlete:          [Use default style ▼]                       │  │
│  │                                                                │  │
│  │  + Add custom instructions per post type:                      │  │
│  │  Race: "Always mention key stats: distance, D+, altitude max"  │  │
│  │  News: "Keep it brief and punchy, lead with the headline fact" │  │
│  └────────────────────────────────────────────────────────────────┘  │
│                                                                      │
│  STYLE SOURCE                                                        │
│  ┌────────────────────────────────────────────────────────────────┐  │
│  │                                                                │  │
│  │  (●) Use my settings above                                     │  │
│  │  ( ) Learn from existing site content (recommended)            │  │
│  │  ( ) Blend: learn from content + apply my overrides above      │  │  
│  │                                                                │  │
│  │  [🔍 Analyze Site Content]   Status: ✅ Analyzed 47 pages     │  │
│  │                              Last run: 3 Feb 2025              │  │
│  │                                                                │  │
│  │  Preview of learned style:                                     │  │
│  │  ┌──────────────────────────────────────────────────────────┐  │  │
│  │  │ "Your site writes with enthusiastic expertise. Sentences │  │  │
│  │  │ are medium-length, mixing vivid descriptions with        │  │  │
│  │  │ practical details. You open race descriptions with       │  │  │
│  │  │ landscape imagery, follow with logistics, and close      │  │  │
│  │  │ with motivational calls to action. Vocabulary is         │  │  │
│  │  │ sport-specific and confident. Tone is warm but           │  │  │
│  │  │ authoritative — like an experienced race director        │  │  │
│  │  │ speaking to fellow runners."                             │  │  │
│  │  └──────────────────────────────────────────────────────────┘  │  │
│  │                                                                │  │
│  └────────────────────────────────────────────────────────────────┘  │
│                                                                      │
│  [Save Style Settings]                                               │
└──────────────────────────────────────────────────────────────────────┘
```

#### 3.4.3 Style Analyzer — Learning from Existing Content

The "Analyze Site Content" feature crawls published content and uses AI to extract a style profile. This runs on-demand (button click) and optionally after each spell check crawl.

```php
class Style_Analyzer {

    /**
     * Analyze existing published content to extract a writing style profile.
     * Uses a sampling strategy to stay within AI token limits.
     */
    public function analyze(): array {
        $samples = $this->collect_samples();
        $analysis = $this->run_analysis( $samples );
        
        update_option( '9w_ai_learned_style', $analysis );
        update_option( '9w_ai_style_analyzed_at', current_time('mysql') );
        
        return $analysis;
    }

    /**
     * Collect a representative sample of content from the site.
     * Strategy: grab content from diverse post types and pages
     * to capture the full range of the site's voice.
     */
    private function collect_samples(): array {
        $samples = [];
        $post_types = get_post_types(['public' => true]);
        
        foreach ( $post_types as $type ) {
            $posts = get_posts([
                'post_type'   => $type,
                'post_status' => 'publish',
                'numberposts' => 10,  // Up to 10 per type
                'orderby'     => 'rand',
            ]);
            
            foreach ( $posts as $post ) {
                $content = $post->post_content;
                
                // Also grab key ACF text fields
                if ( function_exists('get_fields') ) {
                    $fields = get_fields( $post->ID );
                    if ( $fields ) {
                        $content .= "\n\n" . $this->extract_text_fields( $fields );
                    }
                }
                
                // Only include posts with substantial content (>50 words)
                if ( str_word_count( strip_tags($content) ) > 50 ) {
                    $samples[] = [
                        'post_type' => $type,
                        'title'     => $post->post_title,
                        'content'   => wp_strip_all_tags( $content ),
                        'language'  => $this->get_post_language( $post->ID ),
                    ];
                }
            }
        }
        
        // Cap total samples to control token usage
        return array_slice( $samples, 0, 30 );
    }

    /**
     * Send samples to AI for style analysis.
     * Returns a structured style profile.
     */
    private function run_analysis( array $samples ): array {
        // Group samples by language
        $by_language = [];
        foreach ($samples as $s) {
            $by_language[$s['language']][] = $s;
        }
        
        $results = [];
        
        foreach ($by_language as $lang => $lang_samples) {
            // Compile a representative text block (truncate to ~3000 words total)
            $text_block = '';
            foreach ($lang_samples as $sample) {
                $text_block .= "--- {$sample['post_type']}: {$sample['title']} ---\n";
                $text_block .= mb_substr($sample['content'], 0, 500) . "\n\n";
            }
            
            $prompt = $this->build_analysis_prompt( $text_block, $lang );
            
            $router = new AI_Router();
            $provider = $router->get_available_provider();
            $response = $provider->generate_text( $prompt, [
                'max_tokens' => 1000,
                'temperature' => 0.3, // Low creativity for analysis
            ]);
            
            $results[$lang] = $this->parse_analysis_response( $response );
        }
        
        return $results;
    }

    /**
     * The analysis prompt — asks AI to describe the writing style.
     */
    private function build_analysis_prompt( string $text_block, string $lang ): string {
        return <<<PROMPT
Analyze the writing style of the following website content (language: {$lang}).

Return a JSON object with these keys:
{
  "style_summary": "2-3 sentence natural language description of the overall 
                     writing style, suitable for instructing another AI to 
                     write in the same style",
  "tone": "1-3 adjectives describing the tone",
  "formality_level": "casual|semi_formal|formal",
  "avg_sentence_length": "short|medium|long|mixed",
  "vocabulary_level": "simple|moderate|advanced|technical",
  "common_patterns": ["list of recurring structural patterns, e.g. 
                        'opens with landscape description', 
                        'uses bullet lists for logistics',
                        'closes with call to action'"],
  "signature_phrases": ["recurring phrases or expressions unique to this site"],
  "perspective": "first_person|second_person|third_person|mixed",
  "punctuation_habits": "e.g. 'uses exclamation marks frequently', 
                          'favors em-dashes over parentheses'",
  "domain_terms_detected": ["sport/industry terms used naturally in the text"]
}

Analyze ONLY the style, not the content/topics. The goal is to capture 
the *voice* so future content can match it.

Content to analyze:
{$text_block}
PROMPT;
    }

    /**
     * Recursively extract text values from ACF fields array.
     */
    private function extract_text_fields( $fields, $depth = 0 ): string {
        if ( $depth > 3 ) return ''; // Prevent infinite recursion
        
        $text = '';
        foreach ( (array) $fields as $key => $value ) {
            if ( is_string($value) && strlen($value) > 20 ) {
                $text .= $value . "\n";
            } elseif ( is_array($value) ) {
                $text .= $this->extract_text_fields( $value, $depth + 1 );
            }
        }
        return $text;
    }
}
```

**Stored analysis result example:**

```php
// wp_options key: '9w_ai_learned_style'
$learned_style = [
    'fr' => [
        'style_summary' => 'Écriture enthousiaste et experte. Mélange de descriptions 
            vivantes du paysage avec des informations pratiques. Le ton est chaleureux 
            mais autoritaire — comme un directeur de course expérimenté parlant à des 
            coureurs passionnés.',
        'tone' => 'enthusiastic, expert, welcoming',
        'formality_level' => 'semi_formal',
        'avg_sentence_length' => 'mixed',
        'vocabulary_level' => 'technical',
        'common_patterns' => [
            'Opens race descriptions with vivid landscape imagery',
            'Follows with key stats: distance, D+, altitude',
            'Practical info in clear short paragraphs',
            'Closes with motivational call to action or inscription link',
        ],
        'signature_phrases' => [
            'Au cœur des Alpes',
            'Un parcours exceptionnel',
            'Venez vivre l\'aventure',
        ],
        'perspective' => 'mixed', // third for descriptions, second for practical
        'punctuation_habits' => 'Uses exclamation marks for emphasis, 
            occasional em-dashes',
        'domain_terms_detected' => [
            'dénivelé positif', 'ravitaillement', 'balisage',
            'barrière horaire', 'ITRA', 'semi-autosuffisance',
        ],
    ],
    'en' => [
        // Same structure for English content if present
    ],
];
```

#### 3.4.4 Style Guide Compiler

The `Style_Guide` class merges all three layers (site profile, manual style, learned style) into a single prompt block that gets prepended to every AI request.

```php
class Style_Guide {

    /**
     * Compile the full style context for a given post.
     * Merges: site profile + style settings + learned style.
     * 
     * @param int    $post_id  The post being edited
     * @param string $language Target language
     * @return string  Style instructions block for the AI prompt
     */
    public function compile( int $post_id, string $language ): string {
        $profile  = get_option( '9w_ai_site_profile', [] );
        $style    = get_option( '9w_ai_style_settings', [] );
        $learned  = get_option( '9w_ai_learned_style', [] );
        $source   = $style['style_source'] ?? 'settings'; 
        // 'settings' | 'learned' | 'blend'
        
        $post_type = get_post_type( $post_id );
        $output = [];
        
        // --- SITE IDENTITY (always included) ---
        $output[] = 'SITE IDENTITY:';
        if ( !empty($profile['description']) ) {
            $output[] = "- About: {$profile['description']}";
        }
        if ( !empty($profile['site_type']) ) {
            $output[] = "- Type: {$profile['site_type']}";
        }
        if ( !empty($profile['industry']) ) {
            $output[] = "- Industry: {$profile['industry']}";
        }
        if ( !empty($profile['geographic_focus']) ) {
            $output[] = "- Location/focus: {$profile['geographic_focus']}";
        }
        
        // --- AUDIENCE ---
        $output[] = "\nAUDIENCE:";
        if ( !empty($profile['audience_description']) ) {
            $output[] = "- {$profile['audience_description']}";
        }
        if ( !empty($profile['audience_expertise']) ) {
            $expertise_map = [
                'beginner' => 'Explain all terminology, assume no prior knowledge',
                'knowledgeable' => 'Use domain terminology freely, audience knows the subject',
                'expert' => 'Assume deep technical knowledge, be precise and concise',
            ];
            $output[] = "- Expertise: " . ($expertise_map[$profile['audience_expertise']] ?? '');
        }
        if ( !empty($profile['address_mode']) ) {
            $output[] = "- Address readers as: \"{$profile['address_mode']}\"";
        }
        
        // --- WRITING STYLE ---
        $output[] = "\nWRITING STYLE:";
        
        if ( $source === 'learned' || $source === 'blend' ) {
            // Use learned style as base
            $lang_style = $learned[$language] ?? $learned['fr'] ?? [];
            if ( !empty($lang_style['style_summary']) ) {
                $output[] = "- Voice: {$lang_style['style_summary']}";
            }
            if ( !empty($lang_style['common_patterns']) ) {
                $output[] = "- Content patterns: " . implode('; ', $lang_style['common_patterns']);
            }
            if ( !empty($lang_style['signature_phrases']) ) {
                $output[] = "- Characteristic phrases to use naturally: " 
                    . implode(', ', array_map(fn($p) => "\"{$p}\"", $lang_style['signature_phrases']));
            }
            if ( !empty($lang_style['perspective']) ) {
                $output[] = "- Perspective: {$lang_style['perspective']}";
            }
        }
        
        if ( $source === 'settings' || $source === 'blend' ) {
            // Apply manual style settings (override or supplement learned)
            $sliders = ['formality', 'enthusiasm', 'complexity', 'sentence_length'];
            foreach ($sliders as $slider) {
                if ( isset($style[$slider]) ) {
                    $output[] = "- " . ucfirst($slider) . ": {$style[$slider]}/10";
                }
            }
        }
        
        // --- POST TYPE OVERRIDES ---
        $type_overrides = $style['post_type_overrides'][$post_type] ?? null;
        if ( $type_overrides && $type_overrides !== 'default' ) {
            $output[] = "\nPOST TYPE NOTES ({$post_type}):";
            if ( !empty($type_overrides['style_modifier']) ) {
                $output[] = "- Style adjustment: {$type_overrides['style_modifier']}";
            }
            if ( !empty($type_overrides['instructions']) ) {
                $output[] = "- Specific instructions: {$type_overrides['instructions']}";
            }
        }
        
        // --- TERMINOLOGY ---
        if ( !empty($profile['domain_terms']) ) {
            $output[] = "\nTERMINOLOGY:";
            $output[] = "- Use these terms naturally: " . implode(', ', $profile['domain_terms']);
        }
        if ( !empty($profile['avoid_terms']) ) {
            $output[] = "- AVOID these words/phrases: " . implode(', ', $profile['avoid_terms']);
        }
        
        return implode("\n", $output);
    }
}
```

#### 3.4.5 Integration with Context Builder

The Context Builder (§3.3) is updated to incorporate the style guide:

```php
class Context_Builder {

    public function build_prompt( $field_id, $post_id, $user_guidance = '' ): string {
        
        // NEW: Get compiled style guide
        $style_guide = new Style_Guide();
        $language = $this->get_target_language( $post_id );
        $style_block = $style_guide->compile( $post_id, $language );
        
        // Field context (unchanged from §3.3)
        $field_context = $this->build_field_context( $field_id, $post_id );
        
        // Assemble final prompt
        $prompt = "You are a writing assistant.\n\n";
        $prompt .= $style_block . "\n\n";     // Site identity + style
        $prompt .= $field_context . "\n\n";    // Field-specific context  
        
        if ( $user_guidance ) {
            $prompt .= "User guidance: {$user_guidance}\n\n";
        }
        
        $prompt .= $this->get_task_instruction( $mode, $language );
        
        return $prompt;
    }
}
```

#### 3.4.6 Style Analysis Caching & Refresh

```php
// The learned style profile is:
// - Stored in wp_options (persistent, survives cache flushes)
// - Cached in Redis via object cache for fast reads
// - Refreshed on-demand via "Analyze Site Content" button
// - Optionally auto-refreshed monthly via WP Cron
// - Per-language (separate analysis for FR and EN content)

// Token budget per analysis run:
// ~30 samples × ~500 chars each = ~15,000 chars input ≈ 4,000 tokens
// + ~1,000 tokens output per language
// Total: ~5,000-6,000 tokens per language per analysis
// Well within free-tier limits for a monthly run
```

### 3.5 Prompting Tips

A "Prompting tips" toggle appears next to every Guidance label (both single-field panels and bulk fill). Clicking it opens a shared floating panel positioned below the trigger, containing five tips and three example prompts to help non-AI-savvy users write effective guidance.

**Tips:**
1. **Be specific** — Describe the tone, audience, and length.
2. **Give context** — Mention what the content is for.
3. **Set the tone** — Use words like "casual," "formal," "friendly," etc.
4. **Request a structure** — Ask for short sentences, key points, a specific layout.
5. **Iterate** — Accept the suggestion, tweak guidance, then hit Improve.

**Implementation:** A single `#nwai-tips-panel` DOM element is created once and appended to `<body>`. Per-field trigger buttons position the shared panel via `getBoundingClientRect()`. Click-outside-to-close dismisses it. All strings are translatable (French translations included).

### 3.6 Language Detection

```php
// Priority order for determining target language:
// 1. User's explicit selection in the AI panel (FR/EN toggle)
// 2. Polylang: pll_get_post_language( $post_id )
// 3. WPML: apply_filters( 'wpml_post_language_details', null, $post_id )
// 4. Existing field content language (auto-detect via AI)
// 5. Site locale as fallback
```

### 3.7 Action Buttons Behavior

| Button | When visible | Behavior |
|--------|-------------|----------|
| **Generate** | Field is empty | Creates new text from context + guidance |
| **Improve** | Field has content | Pre-fills suggestion with improved version |
| **Retry** | After generation | Re-generates with same params (different output) |
| **Accept** | Suggestion exists | Copies suggestion into the original field |
| **Edit** | Suggestion exists | Makes the suggestion editable before accepting |
| **Shorter** | Suggestion exists | Re-generates requesting fewer words |
| **Longer** | Suggestion exists | Re-generates requesting more detail |
| **FR / EN** | Always | Toggle target language |

### 3.8 AJAX Endpoints

```php
// All endpoints use wp_ajax_ hooks (authenticated only)

POST /wp-admin/admin-ajax.php
    action: '9w_ai_generate'
    nonce: '9w_ai_nonce'
    post_id: 123
    field_id: 'field_abc123' | 'post_title' | 'post_content' | 'excerpt'
    existing_text: '...'
    guidance: '...'
    language: 'fr'
    mode: 'generate' | 'improve' | 'shorter' | 'longer'

Response: {
    success: true,
    data: {
        text: 'Generated text...',
        provider: 'gemini',
        tokens_used: 245,
        language: 'fr'
    }
}
```

### 3.9 JavaScript — Field Detection & UI Injection

```javascript
// writing-assistant.js (loaded on post edit screens only)

class WritingAssistant {
    
    constructor() {
        this.fields = [];
        this.init();
    }
    
    init() {
        // Wait for ACF fields to be ready
        if (window.acf) {
            acf.addAction('ready', () => this.detectFields());
            acf.addAction('append', ($el) => this.detectFields($el));
            // ↑ handles dynamically added repeater/flex rows
        } else {
            document.addEventListener('DOMContentLoaded', () => this.detectFields());
        }
    }
    
    detectFields(scope = document) {
        // Native WP fields
        this.injectBar('#title-prompt-text, #title', 'post_title', 'text');
        this.injectBar('#excerpt', 'excerpt', 'textarea');
        this.injectToolbarButton('#content', 'post_content', 'wysiwyg');
        
        // ACF fields
        scope.querySelectorAll('.acf-field').forEach(fieldEl => {
            const type = fieldEl.dataset.type;
            const key  = fieldEl.dataset.key;
            
            if (['text'].includes(type)) {
                this.injectBar(fieldEl.querySelector('input[type="text"]'), key, 'text');
            }
            if (['textarea'].includes(type)) {
                this.injectBar(fieldEl.querySelector('textarea'), key, 'textarea');
            }
            if (['wysiwyg'].includes(type)) {
                this.injectToolbarButton(fieldEl.querySelector('.wp-editor-area'), key, 'wysiwyg');
            }
        });
    }
    
    injectBar(targetEl, fieldId, fieldType) {
        // Create collapsed bar element after the target field
        // Toggle expands/collapses the AI panel
    }
    
    injectToolbarButton(editorEl, fieldId, fieldType) {
        // Add ✨ button to TinyMCE toolbar
        // Click opens the side panel
    }
}
```

---

## 4. Frontend Spell Checker — Feature Spec

### 4.1 Crawling Strategy

```php
class Crawler {
    
    /**
     * Get all public URLs to check.
     * Combines multiple discovery methods.
     */
    public function get_urls(): array {
        $urls = [];
        
        // 1. All published posts/pages/CPTs
        $public_types = get_post_types(['public' => true]);
        foreach ($public_types as $type) {
            $posts = get_posts([
                'post_type'   => $type,
                'post_status' => 'publish',
                'numberposts' => -1,
                'fields'      => 'ids',
            ]);
            foreach ($posts as $id) {
                $urls[] = [
                    'url'     => get_permalink($id),
                    'post_id' => $id,
                    'type'    => $type,
                    'title'   => get_the_title($id),
                ];
            }
        }
        
        // 2. Archive pages, taxonomy pages (optional)
        // 3. Custom URLs from settings
        
        return $urls;
    }
    
    /**
     * Fetch rendered page content.
     * Strips HTML, scripts, styles — extracts visible text only.
     */
    public function fetch_text( string $url ): string {
        $response = wp_remote_get( $url, [
            'timeout'   => 30,
            'sslverify' => false, // Local/staging sites
        ]);
        
        if ( is_wp_error( $response ) ) return '';
        
        $html = wp_remote_retrieve_body( $response );
        
        // Parse with DOMDocument
        $doc = new \DOMDocument();
        @$doc->loadHTML( mb_convert_encoding($html, 'HTML-ENTITIES', 'UTF-8') );
        
        // Remove script, style, nav, header, footer elements
        $xpath = new \DOMXPath($doc);
        foreach (['script','style','nav','header','footer','noscript'] as $tag) {
            $nodes = $xpath->query("//{$tag}");
            foreach ($nodes as $node) {
                $node->parentNode->removeChild($node);
            }
        }
        
        // Extract visible text from main content area
        $main = $xpath->query('//main | //article | //*[@id="content"]');
        if ($main->length > 0) {
            return $this->clean_text( $main->item(0)->textContent );
        }
        
        // Fallback: body text
        $body = $doc->getElementsByTagName('body');
        return $body->length > 0 
            ? $this->clean_text($body->item(0)->textContent) 
            : '';
    }
}
```

### 4.2 Spell Check Processing

Two approaches, depending on provider availability:

**Approach A: AI-powered (primary — uses the same provider rotation)**

```php
// Send text chunks to AI with prompt:
$prompt = "Check the following text for spelling and grammar errors. 
Language: {$language}. 
Return ONLY a JSON array of errors found. Each error should have:
- 'original': the incorrect text
- 'suggestion': the corrected text  
- 'type': 'spelling' | 'grammar' | 'punctuation'
- 'context': the sentence containing the error

Text to check:
{$text}";
```

**Approach B: PHP-based fallback (pspell/hunspell)**

```php
// Use PHP's pspell extension or shell out to hunspell
// as a fallback when AI providers are all rate-limited
$pspell = pspell_new('fr', '', '', 'utf-8');
// Check word by word, get suggestions
```

### 4.3 Scheduling & Scan Pacing

The scheduler processes pages in batches of 5, with adaptive pacing to stay within free-tier API limits.

**Key design decisions:**

- **Daily page cap (200 pages/day):** Sites with more than 200 pages are scanned across multiple days automatically. A transient tracks daily usage and resets at midnight.
- **Adaptive batch delay:** Small sites (≤50 pages) use 5s delays between batches; medium sites (≤200) use 15s; larger sites use 30s. This prevents rate-limit exhaustion.
- **Pause/resume:** When the daily cap is hit mid-scan, the scan pauses and schedules automatic resumption the next day. Users see a "Scan paused — daily limit reached" message.
- **Cancel scan:** Users can cancel a running or paused scan at any time via a Cancel button.
- **Pre-scan page count:** Before starting, the confirm dialog shows the total page count so users know what to expect (e.g., "This will scan 47 pages using AI. Up to 200 pages are checked per day — larger scans continue automatically over multiple days.").

```php
class Scheduler {

    const CRON_HOOK     = '9w_ai_spellcheck_cron';
    const DAILY_PAGE_CAP = 200;

    public function start_scan() {
        // Initialize scan state, clear daily budget transient,
        // schedule first batch via wp_schedule_single_event
    }

    public function cancel_scan() {
        // Clear scheduled cron, reset scan state
    }

    public function run_batch() {
        // Check daily budget (transient tracks pages processed today)
        // If budget exhausted → pause_scan()
        // Otherwise process batch of 5 pages
        // Schedule next batch with adaptive delay
    }

    public function pause_scan() {
        // Set paused flag in scan state
        // Schedule resume for next day
    }

    public function resume_scan() {
        // Clear paused flag and daily transient
        // Continue processing from saved offset
    }

    public function get_total_pages(): int {
        // Returns scannable page count without starting a scan
    }

    public function get_scan_status(): array {
        // Returns: in_progress, paused, current_offset, total_urls,
        //          last_complete, next_scheduled, started_at
    }

    private function get_batch_delay(): int {
        // ≤50 pages → 5s, ≤200 → 15s, >200 → 30s
    }
}
```

### 4.4 Database Storage

```sql
-- Custom table for spell check results
CREATE TABLE {prefix}9w_ai_spelling_errors (
    id             BIGINT(20) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id        BIGINT(20) UNSIGNED,
    url            VARCHAR(500) NOT NULL,
    page_title     VARCHAR(255),
    error_text     VARCHAR(255) NOT NULL,
    suggestion     VARCHAR(255),
    error_type     ENUM('spelling', 'grammar', 'punctuation') DEFAULT 'spelling',
    context        TEXT,
    language       VARCHAR(10) DEFAULT 'en',
    status         ENUM('open', 'ignored', 'fixed') DEFAULT 'open',
    scan_date      DATETIME NOT NULL,
    created_at     DATETIME DEFAULT CURRENT_TIMESTAMP,
    
    INDEX idx_post_id (post_id),
    INDEX idx_status (status),
    INDEX idx_scan_date (scan_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Provider usage tracking
CREATE TABLE {prefix}9w_ai_provider_usage (
    id             BIGINT(20) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id    VARCHAR(50) NOT NULL,
    feature        ENUM('writing', 'spelling') NOT NULL,
    tokens_used    INT UNSIGNED DEFAULT 0,
    calls_made     INT UNSIGNED DEFAULT 1,
    usage_date     DATE NOT NULL,
    
    UNIQUE KEY idx_provider_date (provider_id, feature, usage_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 4.5 Dashboard Widget

The "Spelling & Grammar Errors" widget appears on the WordPress dashboard.

**Widget states:**

1. **Idle** — Shows last scan date, page count, next scheduled scan, and "Run Scan Now" button
2. **Confirm** — Before starting, a dialog shows the total page count: "This will scan 47 pages using AI. Up to 200 pages are checked per day — larger scans continue automatically over multiple days."
3. **Running** — Progress bar with "Scanning page 12 of 47 (26%)", hint text ("Each page is checked by AI. You can leave this page — the scan continues in the background."), and Cancel button
4. **Paused** — Amber message: "Scan paused — daily limit reached. Will resume automatically tomorrow." with Cancel button
5. **Results** — Error list grouped by page, or "No spelling or grammar errors found."

**Error list features:**
- Grouped by page, sorted by error count (most errors first)
- Each error shows: error word → suggestion, type badge (spelling/grammar/punctuation)
- **[Edit]** → links to `post.php?post={id}&action=edit` to edit the post
- **[Ignore]** → marks as ignored (won't show again for this error on this page)
- **[Add to dictionary]** → adds word to custom dictionary, removes all instances of this word from results
- Pages with >5 errors show "... and N more errors" with a link to settings

**Admin bar alert:**
When open spelling errors exist, an amber spellcheck icon appears in the WordPress admin bar on all admin pages, showing the error count (e.g., "3 spelling errors"). Clicking it scrolls to the dashboard widget. Uses `_n()` for proper singular/plural.

### 4.6 Custom Dictionary

```php
// Stored in wp_options as serialized array
// Key: '9w_ai_custom_dictionary'
// Value: ['parcours' => 'all', 'chrono' => 'all', 'UTMB' => 'all', ...]

// The custom dictionary is sent with every spell check request
// so the AI/pspell knows to skip these words
```

**Dictionary management (Settings → Spell Checker tab):**
- Add words manually via text input
- Remove individual words (× button on each chip)
- Import from `.txt` file (one word per line, deduplicates)
- Export to `.txt` file
- "Clear all" button (with confirmation)
- Words can also be added from the dashboard widget via "Add to dictionary" on any error

**Glossary merge:** The spell checker automatically merges the Site Profile glossary terms (§3.4.1 domain terminology) with the custom dictionary. This ensures domain terms listed in the glossary are never flagged as spelling errors, without requiring the user to add them twice.

---

## 5. Caching Considerations

Since the sites use Redis (Object Cache Pro) and Cloudflare:

### 5.1 Plugin Cache Strategy

```php
// The plugin itself doesn't need heavy caching because:
// - Writing assistant is real-time AJAX (not cached)
// - Spell check results are in a custom DB table (not object cache)

// BUT we need to be careful about:

// 1. Spell checker crawling: fetch from origin, bypass Cloudflare cache
add_filter('9w_ai_crawler_request_args', function($args) {
    $args['headers']['Cache-Control'] = 'no-cache';
    $args['headers']['X-9W-Spellcheck'] = '1'; // Custom header to identify
    // Optionally: hit origin directly if we know the server IP
    return $args;
});

// 2. After fixing a spelling error, purge the relevant page from Cloudflare
// if the site uses a CF cache purge plugin, hook into post save:
add_action('save_post', function($post_id) {
    // Most CF plugins already handle this
    // Only relevant if we add a "quick fix" feature that auto-corrects
});

// 3. Provider usage tracking: use object cache for rate limiting (fast reads)
function get_provider_usage($provider_id) {
    $cache_key = "9w_ai_usage_{$provider_id}_" . date('Y-m-d');
    $usage = wp_cache_get($cache_key, '9w_ai');
    
    if (false === $usage) {
        $usage = $this->db_get_usage($provider_id);
        wp_cache_set($cache_key, $usage, '9w_ai', HOUR_IN_SECONDS);
    }
    
    return $usage;
}
```

### 5.2 What NOT to Cache

- AI generation responses (always fresh)
- Crawled page text (always fetch fresh from origin)
- Spell check results go to DB not object cache (persistent needed)

### 5.3 What TO Cache (Redis/Object Cache Pro)

- Provider rate limit counters (transients backed by Redis = fast)
- ACF field group definitions (already cached by ACF + Object Cache Pro)
- Custom dictionary (small, read-heavy, changes rarely)

---

## 6. Settings Page

**Location:** Settings → 9W AI Assistant

### Tabs:

**1. Site Profile** *(new — fill out once)*
- Site description (free text — what does your organization do?)
- Site type (radio: event organizer, team/club, news/magazine, shop, portfolio, other)
- Industry/sport (text field)
- Geographic focus (text field)
- Audience description (free text — who visits your site?)
- Audience expertise level (radio: beginner, knowledgeable, expert)
- Reader address mode (radio: vous, tu, you, third person)
- Domain terminology (textarea — key terms the AI should use)
- Terms to avoid (textarea — clichés, competitor names, etc.)
- Completion indicator: shows which sections are filled / empty

**2. Writing Style** *(new — configure + learn)*
- Tone sliders: formality, enthusiasm, complexity, sentence length (1-10)
- Perspective checkboxes (first/second/third person)
- Emoji usage (never/sparingly/freely)
- Exclamation marks (yes/rarely/never)
- Per post type overrides: style modifier dropdown + custom instructions text
- Style source selector (radio: manual settings / learned from content / blend)
- "Analyze Site Content" button with status, last-run date
- Learned style preview (read-only summary of what the AI detected)
- "Re-analyze" button to refresh after major content updates

**3. AI Providers**
- Enable/disable each provider
- Enter own API keys (stored encrypted in `wp_options`)
- Reorder provider priority (drag)
- Live status indicators

**4. Writing Assistant**
- Default language
- Enable/disable for specific post types
- Enable/disable for specific ACF field groups
- Custom system prompt prefix (advanced — appended to all prompts)

**5. Spell Checker**
- Scan frequency: daily / weekly / monthly / manual only
- Post types to scan
- Sections to check: main content / full page / specific CSS selectors
- Custom dictionary management (add/remove words)
- Ignored URLs

**6. Usage & Stats**
- Calls made per provider (chart)
- Tokens used this month
- Style analysis history
- Errors found / fixed over time

---

## 7. Security

```php
// All AJAX handlers verify:
// 1. Nonce
check_ajax_referer('9w_ai_nonce', 'nonce');

// 2. Capability (must be able to edit posts)
if (!current_user_can('edit_posts')) {
    wp_send_json_error('Unauthorized', 403);
}

// 3. Post-level permission
if (!current_user_can('edit_post', $post_id)) {
    wp_send_json_error('Cannot edit this post', 403);
}

// API keys stored encrypted
function store_api_key($provider, $key) {
    $encrypted = openssl_encrypt(
        $key,
        'AES-256-CBC',
        wp_salt('auth'),
        0,
        substr(wp_salt('secure_auth'), 0, 16)
    );
    update_option("9w_ai_key_{$provider}", $encrypted);
}
```

---

## 8. Internationalization

```php
// Plugin is fully translatable
// Text domain: '9w-ai-assistant'
// All strings wrapped in __() / _e() / esc_html__()

// French translations ship with the plugin (languages/ dir)
// AI prompts include language context so responses match

// The writing assistant UI labels adapt:
// EN: "Generate" / "Improve" / "Shorter" / "Longer"
// FR: "Générer" / "Améliorer" / "Raccourcir" / "Allonger"
```

---

## 9. Build Phases

### Phase 1 — Foundation ✅
- [x] Plugin skeleton, activation/deactivation hooks
- [x] Settings page framework with tabbed navigation
- [x] Site Profile tab — questionnaire form + storage
- [x] AI provider abstraction + Mock + Gemini providers
- [x] AI Router with provider rotation
- [x] Basic AJAX endpoint for text generation
- [x] Writing assistant UI for ACF `text` fields + native post title

### Phase 2 — Full Writing Assistant ✅
- [x] Writing Style tab — sliders, perspective, per-post-type overrides
- [x] Style Guide compiler (merge profile + settings into prompt block)
- [x] Support all field types (textarea, wysiwyg, native WP)
- [x] Context builder (field labels, instructions, page context + style guide)
- [x] TinyMCE toolbar button + side panel for WYSIWYG
- [x] ACF repeater/group/flex content subfield support
- [x] Language detection (Polylang integration)
- [x] Improve / Shorter / Longer functionality

### Phase 3 — Style Learning + Provider Rotation ✅
- [x] Style Analyzer — content sampling + AI analysis
- [x] "Analyze Site Content" button + progress UI
- [x] Learned style preview display
- [x] Blend mode (learned + manual overrides)
- [x] Per-language style profiles
- [x] Add Groq, Mistral, OpenAI, Anthropic providers
- [x] Free-tier rotation logic + rate limit tracking
- [x] Own API key support
- [x] Usage tracking + stats page

### Phase 4 — Spell Checker ✅
- [x] Frontend crawler
- [x] AI-powered spell checking + pspell fallback
- [x] Custom database table + results storage
- [x] WP Cron scheduling with adaptive pacing + daily page cap (200/day)
- [x] Dashboard widget with progress bar, cancel, pause/resume
- [x] Admin bar alert (amber icon + error count on all admin pages)
- [x] Custom dictionary (add/remove, import/export, clear all, glossary merge)
- [x] Spell checker enable/disable toggle
- [x] "Edit" deep-link to post editor

### Phase 5 — Polish (in progress)
- [x] French translations (.pot + .po + .mo)
- [x] Onboarding notice: prompt to fill Site Profile on first activation
- [x] Accept flash animation (green highlight on field accept)
- [x] Scan UX: confirm with page count, progress bar, cancel, pause state
- [x] Large site handling: adaptive batch delays, daily page budget, auto-resume
- [x] Custom dictionary UX: import/export, inline clear-all chip
- [x] Admin bar spelling alert
- [x] Glossary-dictionary merge (Site Profile terms used in spell checker)
- [x] Prompting tips — floating panel with guidance tips + examples, shared across all fields
- [ ] Error handling edge cases (network errors, timeouts, empty fields)
- [ ] Performance testing with many fields / large sites
- [ ] Final CSS polish

---

## 10. Distribution & Auto-Updates

The plugin is distributed via a public GitHub repository using [YahnisElsts/plugin-update-checker](https://github.com/YahnisElsts/plugin-update-checker) (PUC). It is not listed on the WordPress plugin directory.

**Repository:** `https://github.com/dbrabyn/9w-ai-assistant/`

**How it works:**
- PUC is bundled in `vendor/plugin-update-checker/` (committed to the repo, not a Composer dependency)
- On each WP admin page load, PUC checks the GitHub repo for new releases
- When a tagged release (e.g. `v1.1.0`) has a higher version than the installed plugin, WP shows the standard update notification
- Client sites update via the normal WP admin Updates screen — no manual file transfer needed

**Release workflow:**
1. Bump `Version:` in the plugin header and `NWAI_VERSION` constant
2. Commit and push to `main`
3. Create a GitHub release with a tag matching the version (e.g. `v1.1.0`)
4. All client sites see the update within 12 hours (or immediately via Dashboard → Updates)

**Why public repo:** No auth tokens needed on client sites. The plugin contains no secrets (API keys are entered per-site). Can be made private later if commercialized — PUC supports token-based auth for private repos.

---

## 11. Future Considerations

- **Gutenberg support** — add a sidebar panel or block toolbar button (if ever needed)
- **Bulk generation** — generate all empty fields on a page in one go
- **Translation assist** — "Translate this field to FR/EN" button
- **Style drift detection** — compare new content against learned style, warn if it deviates
- **Per-author style profiles** — different voice for different authors/contributors
- **Content brief mode** — generate a full content brief from site profile + page structure before writing
- **Style A/B testing** — generate same content in two different tones, let user pick
- **SEO integration** — optimize text for keywords (Yoast/RankMath data as context)
- **Diff view** — show what changed between original and suggestion (track changes style)
- **Multisite support** — network-level settings, shared custom dictionary and site profile
- **Auto-refresh style analysis** — trigger re-analysis after N new posts are published
