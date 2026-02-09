<?php
/**
 * Settings page template — tabbed interface.
 *
 * @var NWAI\Settings $this
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$active_tab = sanitize_text_field( $_GET['tab'] ?? 'site-profile' );
$profile    = get_option( '9w_ai_site_profile', [] );
$providers  = get_option( '9w_ai_provider_settings', [] );
$style      = get_option( '9w_ai_style_settings', [] );
$all_providers = \NWAI\Settings::get_providers();

$tabs = [
    'site-profile'     => __( 'Site Profile', '9w-ai-assistant' ),
    'writing-style'    => __( 'Writing Style', '9w-ai-assistant' ),
    'ai-providers'     => __( 'AI Providers', '9w-ai-assistant' ),
    'spell-checker'    => __( 'Spell Checker', '9w-ai-assistant' ),
    'usage'            => __( 'Usage & Stats', '9w-ai-assistant' ),
];

// Calculate profile completion (needed for tab badge).
$profile_fields = [
    'description', 'site_type', 'industry', 'geographic_focus',
    'audience_description', 'audience_expertise', 'address_mode',
];
$profile_filled = 0;
foreach ( $profile_fields as $pf ) {
    if ( ! empty( $profile[ $pf ] ) ) {
        ++$profile_filled;
    }
}
$profile_pct       = round( ( $profile_filled / count( $profile_fields ) ) * 100 );
$profile_pct_class = $profile_pct < 40 ? 'nwai-badge-low'
                   : ( $profile_pct < 75 ? 'nwai-badge-mid' : 'nwai-badge-high' );
?>

<div class="wrap nwai-settings">
    <h1><?php esc_html_e( '9W AI Writing Assistant', '9w-ai-assistant' ); ?></h1>

    <nav class="nav-tab-wrapper nwai-tabs">
        <?php foreach ( $tabs as $slug => $label ) : ?>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=9w-ai-assistant&tab=' . $slug ) ); ?>"
               class="nav-tab <?php echo $active_tab === $slug ? 'nav-tab-active' : ''; ?>">
                <?php echo esc_html( $label ); ?>
                <?php if ( 'site-profile' === $slug ) : ?>
                    <span class="nwai-completion-badge <?php echo esc_attr( $profile_pct_class ); ?>"><?php echo $profile_pct; ?>%</span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="nwai-tab-content">

        <?php if ( 'site-profile' === $active_tab ) : ?>
            <!-- ═══ SITE PROFILE TAB ═══ -->

            <form method="post" action="options.php">
                <?php settings_fields( '9w_ai_profile_group' ); ?>

                <div class="nwai-section">
                    <h2><?php esc_html_e( 'About Your Site', '9w-ai-assistant' ); ?></h2>
                    <p class="description"><?php esc_html_e( 'These answers help the AI understand your website and write content that fits naturally.', '9w-ai-assistant' ); ?></p>

                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="nwai-description"><?php esc_html_e( 'What does your site/organization do?', '9w-ai-assistant' ); ?></label>
                            </th>
                            <td>
                                <textarea id="nwai-description" name="9w_ai_site_profile[description]" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'e.g. We run a commercial gym offering group fitness classes, personal training, and nutrition coaching.', '9w-ai-assistant' ); ?>"><?php echo esc_textarea( $profile['description'] ?? '' ); ?></textarea>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><?php esc_html_e( 'Website type', '9w-ai-assistant' ); ?></th>
                            <td>
                                <?php
                                $site_types = [
                                    'business'    => __( 'Business / services', '9w-ai-assistant' ),
                                    'ecommerce'   => __( 'E-commerce / shop', '9w-ai-assistant' ),
                                    'blog'        => __( 'Blog / magazine', '9w-ai-assistant' ),
                                    'portfolio'   => __( 'Portfolio / agency', '9w-ai-assistant' ),
                                    'nonprofit'   => __( 'Non-profit / association', '9w-ai-assistant' ),
                                    'other'       => __( 'Other', '9w-ai-assistant' ),
                                ];
                                $current_type = $profile['site_type'] ?? '';
                                foreach ( $site_types as $value => $label ) :
                                ?>
                                    <label class="nwai-radio-label">
                                        <input type="radio" name="9w_ai_site_profile[site_type]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $current_type, $value ); ?>>
                                        <?php echo esc_html( $label ); ?>
                                    </label><br>
                                <?php endforeach; ?>
                                <input type="text" name="9w_ai_site_profile[site_type_other]" value="<?php echo esc_attr( $profile['site_type_other'] ?? '' ); ?>" class="regular-text nwai-other-input" placeholder="<?php esc_attr_e( 'Specify...', '9w-ai-assistant' ); ?>">
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">
                                <label for="nwai-industry"><?php esc_html_e( 'Industry', '9w-ai-assistant' ); ?></label>
                            </th>
                            <td>
                                <input type="text" id="nwai-industry" name="9w_ai_site_profile[industry]" value="<?php echo esc_attr( $profile['industry'] ?? '' ); ?>" class="regular-text">
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">
                                <label for="nwai-geo"><?php esc_html_e( 'Geographic focus', '9w-ai-assistant' ); ?></label>
                            </th>
                            <td>
                                <input type="text" id="nwai-geo" name="9w_ai_site_profile[geographic_focus]" value="<?php echo esc_attr( $profile['geographic_focus'] ?? '' ); ?>" class="regular-text">
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="nwai-section">
                    <h2><?php esc_html_e( 'Your Audience', '9w-ai-assistant' ); ?></h2>

                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="nwai-audience"><?php esc_html_e( 'Who is your primary audience?', '9w-ai-assistant' ); ?></label>
                            </th>
                            <td>
                                <textarea id="nwai-audience" name="9w_ai_site_profile[audience_description]" rows="3" class="large-text"><?php echo esc_textarea( $profile['audience_description'] ?? '' ); ?></textarea>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><?php esc_html_e( 'Audience expertise level', '9w-ai-assistant' ); ?></th>
                            <td>
                                <?php
                                $expertise_levels = [
                                    'beginner'       => __( 'Beginners — explain everything', '9w-ai-assistant' ),
                                    'knowledgeable'  => __( 'Knowledgeable — use domain terminology freely', '9w-ai-assistant' ),
                                    'expert'         => __( 'Expert / professional — assume deep knowledge', '9w-ai-assistant' ),
                                ];
                                $current_expertise = $profile['audience_expertise'] ?? 'knowledgeable';
                                foreach ( $expertise_levels as $value => $label ) :
                                ?>
                                    <label class="nwai-radio-label">
                                        <input type="radio" name="9w_ai_site_profile[audience_expertise]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $current_expertise, $value ); ?>>
                                        <?php echo esc_html( $label ); ?>
                                    </label><br>
                                <?php endforeach; ?>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><?php esc_html_e( 'How should the site address readers?', '9w-ai-assistant' ); ?></th>
                            <td>
                                <?php
                                $address_modes = [
                                    'formal'       => __( 'Formal — e.g. "vous" in French, formal "you" in English', '9w-ai-assistant' ),
                                    'informal'     => __( 'Informal — e.g. "tu" in French, casual "you" in English', '9w-ai-assistant' ),
                                    'third_person' => __( 'Third person / impersonal — avoids direct address', '9w-ai-assistant' ),
                                ];
                                $current_address = $profile['address_mode'] ?? 'formal';
                                foreach ( $address_modes as $value => $label ) :
                                ?>
                                    <label class="nwai-radio-label">
                                        <input type="radio" name="9w_ai_site_profile[address_mode]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $current_address, $value ); ?>>
                                        <?php echo esc_html( $label ); ?>
                                    </label><br>
                                <?php endforeach; ?>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="nwai-section">
                    <h2><?php esc_html_e( 'Glossary', '9w-ai-assistant' ); ?></h2>

                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="nwai-terms"><?php esc_html_e( 'Key terms the AI should use naturally', '9w-ai-assistant' ); ?></label>
                            </th>
                            <td>
                                <textarea id="nwai-terms" name="9w_ai_site_profile[domain_terms_raw]" rows="6" class="large-text" placeholder="<?php esc_attr_e( 'One term per line...', '9w-ai-assistant' ); ?>"><?php echo esc_textarea( implode( "\n", $profile['domain_terms'] ?? [] ) ); ?></textarea>
                                <p class="description"><?php esc_html_e( 'One term per line. Example: dénivelé positif (D+)', '9w-ai-assistant' ); ?></p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">
                                <label for="nwai-avoid"><?php esc_html_e( 'Terms to avoid', '9w-ai-assistant' ); ?></label>
                            </th>
                            <td>
                                <textarea id="nwai-avoid" name="9w_ai_site_profile[avoid_terms_raw]" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'One term per line...', '9w-ai-assistant' ); ?>"><?php echo esc_textarea( implode( "\n", $profile['avoid_terms'] ?? [] ) ); ?></textarea>
                                <p class="description"><?php esc_html_e( 'Clichés, competitor names, or phrases you never want the AI to use.', '9w-ai-assistant' ); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <?php submit_button( __( 'Save Profile', '9w-ai-assistant' ) ); ?>
            </form>

        <?php elseif ( 'ai-providers' === $active_tab ) : ?>
            <!-- ═══ AI PROVIDERS TAB ═══ -->
            <form method="post" action="options.php">
                <?php settings_fields( '9w_ai_providers_group' ); ?>

                <?php
                $enabled_providers  = $providers['enabled'] ?? [];
                $priority_order     = $providers['priority'] ?? array_keys( $all_providers );
                $stored_keys        = $providers['keys'] ?? [];

                // Per-provider help links.
                $provider_help = [
                    'gemini'     => 'https://aistudio.google.com/app/apikey',
                    'openai'     => 'https://platform.openai.com/api-keys',
                    'anthropic'  => 'https://console.anthropic.com/',
                    'groq'       => 'https://console.groq.com/keys',
                    'mistral'    => 'https://console.mistral.ai/',
                    'deepseek'   => 'https://platform.deepseek.com/',
                    'openrouter' => 'https://openrouter.ai/keys',
                ];
                ?>

                <!-- Security info box -->
                <div class="nwai-key-security-box">
                    <h3><?php esc_html_e( 'API Key Security', '9w-ai-assistant' ); ?></h3>
                    <ul>
                        <li><?php esc_html_e( 'Keys are encrypted before storage and never shared', '9w-ai-assistant' ); ?></li>
                        <li><?php esc_html_e( 'Requests are sent server-side — keys never appear in page source, logs, or errors', '9w-ai-assistant' ); ?></li>
                    </ul>
                    <p class="nwai-key-security-footer"><?php esc_html_e( 'You remain in full control of usage and billing with each provider.', '9w-ai-assistant' ); ?></p>
                </div>

                <div class="nwai-section">
                    <h2><?php esc_html_e( 'AI Providers', '9w-ai-assistant' ); ?></h2>
                    <p class="description"><?php esc_html_e( 'Enter one API key per provider. You can enable one or multiple providers — when one hits its rate limit, the plugin switches to the next. Keys can be changed or removed at any time.', '9w-ai-assistant' ); ?></p>

                    <table class="widefat nwai-providers-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Enabled', '9w-ai-assistant' ); ?></th>
                                <th><?php esc_html_e( 'Provider', '9w-ai-assistant' ); ?></th>
                                <th><?php esc_html_e( 'API Key', '9w-ai-assistant' ); ?></th>
                                <th><?php esc_html_e( 'Status', '9w-ai-assistant' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            foreach ( $priority_order as $provider_id ) :
                                if ( ! isset( $all_providers[ $provider_id ] ) ) continue;
                                $provider_info = $all_providers[ $provider_id ];
                                $is_enabled    = in_array( $provider_id, $enabled_providers, true );
                                $has_key       = ! empty( $stored_keys[ $provider_id ] );
                                $is_mock       = 'mock' === $provider_id;
                                $key_hint      = $has_key ? \NWAI\Settings::get_key_hint( $stored_keys[ $provider_id ] ) : '';
                                $help          = $provider_help[ $provider_id ] ?? null;
                            ?>
                                <tr data-provider="<?php echo esc_attr( $provider_id ); ?>">
                                    <input type="hidden" name="9w_ai_provider_settings[priority][]" value="<?php echo esc_attr( $provider_id ); ?>">
                                    <td>
                                        <input type="checkbox"
                                               name="9w_ai_provider_settings[enabled][]"
                                               value="<?php echo esc_attr( $provider_id ); ?>"
                                               <?php checked( $is_enabled ); ?>>
                                    </td>
                                    <td>
                                        <strong><?php echo esc_html( $provider_info['label'] ); ?></strong>
                                        <?php if ( $help ) : ?>
                                            — <a class="nwai-provider-help" href="<?php echo esc_url( $help ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get API key', '9w-ai-assistant' ); ?> &#8599;</a>
                                        <?php endif; ?>
                                        <br><span class="description"><?php echo esc_html( $provider_info['description'] ); ?></span>
                                        <?php if ( ! empty( $provider_info['model'] ) ) : ?>
                                            · <code class="nwai-provider-model"><?php echo esc_html( $provider_info['model'] ); ?></code>
                                        <?php endif; ?>
                                        <?php if ( ! empty( $provider_info['quota'] ) ) : ?>
                                            · <span class="description nwai-provider-quota"><?php echo esc_html( $provider_info['quota'] ); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ( ! $is_mock ) : ?>
                                            <input type="<?php echo $has_key ? 'text' : 'password'; ?>"
                                                   name="9w_ai_provider_settings[keys][<?php echo esc_attr( $provider_id ); ?>]"
                                                   value="<?php echo esc_attr( $key_hint ); ?>"
                                                   class="regular-text nwai-key-input<?php echo $has_key ? ' nwai-key-hint' : ''; ?>"
                                                   placeholder="<?php esc_attr_e( 'Enter API key...', '9w-ai-assistant' ); ?>"
                                                   autocomplete="off"
                                                   data-provider="<?php echo esc_attr( $provider_id ); ?>"
                                                   data-has-key="<?php echo $has_key ? '1' : '0'; ?>">
                                            <button type="button" class="button button-small nwai-test-key-btn" data-provider="<?php echo esc_attr( $provider_id ); ?>">
                                                <?php esc_html_e( 'Test', '9w-ai-assistant' ); ?>
                                            </button>
                                            <?php if ( 'openrouter' === $provider_id && $has_key ) : ?>
                                                <br>
                                                <input type="text"
                                                       name="9w_ai_provider_settings[openrouter_model]"
                                                       value="<?php echo esc_attr( $providers['openrouter_model'] ?? '' ); ?>"
                                                       class="regular-text"
                                                       placeholder="deepseek/deepseek-chat"
                                                       style="margin-top:4px;">
                                                <p class="description"><?php
                                                    printf(
                                                        /* translators: %s: link to OpenRouter models page */
                                                        esc_html__( 'Model ID (leave blank for default). %s', '9w-ai-assistant' ),
                                                        '<a href="https://openrouter.ai/models" target="_blank" rel="noopener">' . esc_html__( 'Browse models', '9w-ai-assistant' ) . ' &#8599;</a>'
                                                    );
                                                ?></p>
                                            <?php endif; ?>
                                        <?php else : ?>
                                            <span class="description"><?php esc_html_e( 'No key required', '9w-ai-assistant' ); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="nwai-status-cell">
                                        <?php if ( $is_mock && $is_enabled ) : ?>
                                            <span class="nwai-status nwai-status-ok"><?php esc_html_e( 'Available', '9w-ai-assistant' ); ?></span>
                                        <?php elseif ( $is_enabled && $has_key ) : ?>
                                            <span class="nwai-status nwai-status-ok"><?php esc_html_e( 'Key saved', '9w-ai-assistant' ); ?></span>
                                        <?php elseif ( $is_enabled && ! $has_key && ! $is_mock ) : ?>
                                            <span class="nwai-status nwai-status-warn"><?php esc_html_e( 'Missing key', '9w-ai-assistant' ); ?></span>
                                        <?php else : ?>
                                            <span class="nwai-status nwai-status-off"><?php esc_html_e( 'Disabled', '9w-ai-assistant' ); ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php
                            endforeach;
                            ?>
                        </tbody>
                    </table>
                </div>

                <div class="nwai-section">
                    <h2><?php esc_html_e( 'Access Control', '9w-ai-assistant' ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Roles that can use AI', '9w-ai-assistant' ); ?></th>
                            <td>
                                <?php
                                $allowed_roles = $providers['allowed_roles'] ?? [ 'administrator', 'editor', 'author', 'contributor' ];
                                $wp_roles      = wp_roles()->roles;
                                foreach ( $wp_roles as $role_slug => $role_data ) :
                                    $is_admin = 'administrator' === $role_slug;
                                ?>
                                    <label class="nwai-radio-label">
                                        <input type="checkbox"
                                               name="9w_ai_provider_settings[allowed_roles][]"
                                               value="<?php echo esc_attr( $role_slug ); ?>"
                                               <?php checked( $is_admin || in_array( $role_slug, $allowed_roles, true ) ); ?>
                                               <?php disabled( $is_admin ); ?>>
                                        <?php echo esc_html( preg_replace( '#[\s\x{00A0}\x{202F}]*/[\s\x{00A0}\x{202F}]*#u', '/', translate_user_role( $role_data['name'] ) ) ); ?>
                                        <?php if ( $is_admin ) : ?>
                                            <span class="description">(<?php esc_html_e( 'always enabled', '9w-ai-assistant' ); ?>)</span>
                                        <?php endif; ?>
                                    </label><br>
                                <?php endforeach; ?>
                                <?php // Hidden field ensures administrator is always submitted even though its checkbox is disabled. ?>
                                <input type="hidden" name="9w_ai_provider_settings[allowed_roles][]" value="administrator">
                                <p class="description"><?php esc_html_e( 'Unchecked roles will not see the AI writing assistant on post edit screens.', '9w-ai-assistant' ); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <?php submit_button( __( 'Save Providers', '9w-ai-assistant' ) ); ?>
            </form>

            <script>
            jQuery(function($) {
                var nonce = '<?php echo esc_js( wp_create_nonce( '9w_ai_nonce' ) ); ?>';

                // Key hint: on focus, clear the masked hint and switch to password field.
                // On blur, if empty, restore the hint.
                $('.nwai-key-input').on('focus', function() {
                    var $input = $(this);
                    if ($input.hasClass('nwai-key-hint')) {
                        $input.data('hint', $input.val());
                        $input.val('').attr('type', 'password').removeClass('nwai-key-hint');
                    }
                }).on('blur', function() {
                    var $input = $(this);
                    var hint = $input.data('hint');
                    if (hint && $input.val() === '') {
                        $input.val(hint).attr('type', 'text').addClass('nwai-key-hint');
                    }
                });

                $('.nwai-test-key-btn').on('click', function() {
                    var $btn = $(this);
                    var providerId = $btn.data('provider');
                    var $statusCell = $btn.closest('tr').find('.nwai-status-cell');

                    // Grab key from the input field (allows testing before saving).
                    var $keyInput = $btn.closest('tr').find('.nwai-key-input');
                    var keyVal = $keyInput.val() || '';
                    // Don't send masked hints (••••••••...) — let the server use the saved key.
                    var isMasked = keyVal.indexOf('••••') === 0;

                    $btn.prop('disabled', true).addClass('nwai-testing');
                    $statusCell.html('<span class="nwai-status nwai-status-off"><?php echo esc_js( __( 'Testing...', '9w-ai-assistant' ) ); ?></span>');

                    var data = {
                        action: '9w_ai_test_key',
                        nonce: nonce,
                        provider_id: providerId
                    };
                    if (keyVal && !isMasked) {
                        data.api_key = keyVal;
                    }

                    function done() {
                        $btn.prop('disabled', false).removeClass('nwai-testing');
                    }

                    function showError(label, detail) {
                        var html = '<span class="nwai-status nwai-status-error">' + label + '</span>';
                        if (detail) {
                            html += '<p class="description nwai-test-detail">' + $('<span>').text(detail).html() + '</p>';
                        }
                        $statusCell.html(html);
                    }

                    $.post(ajaxurl, data, function(response) {
                        done();
                        if (response.success) {
                            $statusCell.html('<span class="nwai-status nwai-status-ok"><?php echo esc_js( __( 'Connected', '9w-ai-assistant' ) ); ?></span>');
                        } else {
                            var detail = (response.data && response.data.message) || '';
                            showError('<?php echo esc_js( __( 'Invalid', '9w-ai-assistant' ) ); ?>', detail);
                        }
                    }).fail(function(xhr) {
                        done();
                        var detail = '';
                        try {
                            var resp = JSON.parse(xhr.responseText);
                            if (resp.data && resp.data.message) detail = resp.data.message;
                        } catch(e) {}
                        showError('<?php echo esc_js( __( 'Error', '9w-ai-assistant' ) ); ?>', detail);
                    });
                });
            });
            </script>

        <?php elseif ( 'writing-style' === $active_tab ) : ?>
            <!-- ═══ WRITING STYLE TAB ═══ -->
            <form method="post" action="options.php">
                <?php settings_fields( '9w_ai_style_group' ); ?>

                <?php
                $formality       = (int) ( $style['formality'] ?? 5 );
                $enthusiasm      = (int) ( $style['enthusiasm'] ?? 5 );
                $complexity      = (int) ( $style['complexity'] ?? 5 );
                $sentence_length = (int) ( $style['sentence_length'] ?? 5 );
                $emoji_usage     = $style['emoji_usage'] ?? 'sparingly';
                $exclamation     = $style['exclamation_marks'] ?? 'yes';
                $style_source    = $style['style_source'] ?? 'settings';
                $overrides       = $style['post_type_overrides'] ?? [];
                $post_types      = \NWAI\Settings::get_public_post_types();
                ?>

                <div class="nwai-section">
                    <h2><?php esc_html_e( 'AI Style Source', '9w-ai-assistant' ); ?></h2>

                    <?php
                    $learned_style = get_option( '9w_ai_learned_style', [] );
                    $analyzed_at   = get_option( '9w_ai_style_analyzed_at', '' );
                    $has_learned   = ! empty( $learned_style );
                    ?>

                    <table class="form-table">
                        <tr>
                            <td>
                                <label class="nwai-radio-label">
                                    <input type="radio" name="9w_ai_style_settings[style_source]" value="settings" <?php checked( $style_source, 'settings' ); ?>>
                                    <?php esc_html_e( 'Use my settings below', '9w-ai-assistant' ); ?>
                                </label><br>
                                <label class="nwai-radio-label">
                                    <input type="radio" name="9w_ai_style_settings[style_source]" value="learned" <?php checked( $style_source, 'learned' ); ?> <?php disabled( ! $has_learned ); ?>>
                                    <?php esc_html_e( 'Learn from existing site content (posts, pages…)', '9w-ai-assistant' ); ?>
                                    <?php if ( ! $has_learned ) : ?>
                                        <span class="description">(<?php esc_html_e( 'run analysis first', '9w-ai-assistant' ); ?>)</span>
                                    <?php endif; ?>
                                </label><br>
                                <label class="nwai-radio-label">
                                    <input type="radio" name="9w_ai_style_settings[style_source]" value="blend" <?php checked( $style_source, 'blend' ); ?> <?php disabled( ! $has_learned ); ?>>
                                    <?php esc_html_e( 'Blend: learn from content + apply my overrides', '9w-ai-assistant' ); ?>
                                    <?php if ( ! $has_learned ) : ?>
                                        <span class="description">(<?php esc_html_e( 'run analysis first', '9w-ai-assistant' ); ?>)</span>
                                    <?php endif; ?>
                                </label>
                            </td>
                        </tr>
                    </table>

                    <div class="nwai-analyze-section">
                        <button type="button" id="nwai-analyze-btn" class="button button-secondary">
                            <?php esc_html_e( 'Analyze Site Content', '9w-ai-assistant' ); ?>
                        </button>
                        <span id="nwai-analyze-status" class="nwai-analyze-status">
                            <?php if ( $analyzed_at ) : ?>
                                <?php
                                printf(
                                    /* translators: %s: date of last analysis */
                                    esc_html__( 'Last analyzed: %s', '9w-ai-assistant' ),
                                    esc_html( $analyzed_at )
                                );
                                ?>
                            <?php endif; ?>
                        </span>
                        <div id="nwai-analyze-spinner" class="spinner" style="float:none;"></div>
                    </div>

                    <?php if ( $has_learned ) : ?>
                        <div class="nwai-learned-preview">
                            <h3><?php esc_html_e( 'Learned Style Preview', '9w-ai-assistant' ); ?></h3>
                            <?php foreach ( $learned_style as $lang_code => $lang_data ) :
                                if ( ! is_array( $lang_data ) || ! empty( $lang_data['error'] ) ) continue;
                            ?>
                                <div class="nwai-learned-lang">
                                    <strong><?php echo esc_html( strtoupper( $lang_code ) ); ?>:</strong>
                                    <?php if ( ! empty( $lang_data['style_summary'] ) ) : ?>
                                        <blockquote class="nwai-style-preview-text"><?php echo esc_html( $lang_data['style_summary'] ); ?></blockquote>
                                    <?php endif; ?>
                                    <?php if ( ! empty( $lang_data['tone'] ) ) : ?>
                                        <p><em><?php esc_html_e( 'Tone:', '9w-ai-assistant' ); ?></em> <?php echo esc_html( $lang_data['tone'] ); ?></p>
                                    <?php endif; ?>
                                    <?php if ( ! empty( $lang_data['common_patterns'] ) ) : ?>
                                        <p><em><?php esc_html_e( 'Patterns:', '9w-ai-assistant' ); ?></em> <?php echo esc_html( implode( ' / ', $lang_data['common_patterns'] ) ); ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div id="nwai-analyze-result"></div>
                </div>

                <div class="nwai-section">
                    <h2><?php esc_html_e( 'Tone & Voice of Generated Text', '9w-ai-assistant' ); ?></h2>

                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Formality', '9w-ai-assistant' ); ?></th>
                            <td>
                                <div class="nwai-slider-row">
                                    <span class="nwai-slider-label-low"><?php esc_html_e( 'Casual', '9w-ai-assistant' ); ?></span>
                                    <input type="range" name="9w_ai_style_settings[formality]" min="1" max="10" value="<?php echo esc_attr( $formality ); ?>" class="nwai-range-slider">
                                    <span class="nwai-slider-label-high"><?php esc_html_e( 'Formal', '9w-ai-assistant' ); ?></span>
                                    <span class="nwai-slider-value"><?php echo esc_html( $formality ); ?>/10</span>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Enthusiasm', '9w-ai-assistant' ); ?></th>
                            <td>
                                <div class="nwai-slider-row">
                                    <span class="nwai-slider-label-low"><?php esc_html_e( 'Neutral', '9w-ai-assistant' ); ?></span>
                                    <input type="range" name="9w_ai_style_settings[enthusiasm]" min="1" max="10" value="<?php echo esc_attr( $enthusiasm ); ?>" class="nwai-range-slider">
                                    <span class="nwai-slider-label-high"><?php esc_html_e( 'Very enthusiastic', '9w-ai-assistant' ); ?></span>
                                    <span class="nwai-slider-value"><?php echo esc_html( $enthusiasm ); ?>/10</span>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Complexity', '9w-ai-assistant' ); ?></th>
                            <td>
                                <div class="nwai-slider-row">
                                    <span class="nwai-slider-label-low"><?php esc_html_e( 'Simple', '9w-ai-assistant' ); ?></span>
                                    <input type="range" name="9w_ai_style_settings[complexity]" min="1" max="10" value="<?php echo esc_attr( $complexity ); ?>" class="nwai-range-slider">
                                    <span class="nwai-slider-label-high"><?php esc_html_e( 'Sophisticated', '9w-ai-assistant' ); ?></span>
                                    <span class="nwai-slider-value"><?php echo esc_html( $complexity ); ?>/10</span>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Sentence length', '9w-ai-assistant' ); ?></th>
                            <td>
                                <div class="nwai-slider-row">
                                    <span class="nwai-slider-label-low"><?php esc_html_e( 'Short', '9w-ai-assistant' ); ?></span>
                                    <input type="range" name="9w_ai_style_settings[sentence_length]" min="1" max="10" value="<?php echo esc_attr( $sentence_length ); ?>" class="nwai-range-slider">
                                    <span class="nwai-slider-label-high"><?php esc_html_e( 'Long', '9w-ai-assistant' ); ?></span>
                                    <span class="nwai-slider-value"><?php echo esc_html( $sentence_length ); ?>/10</span>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Emoji usage', '9w-ai-assistant' ); ?></th>
                            <td>
                                <?php
                                $emoji_options = [
                                    'never'     => __( 'Never', '9w-ai-assistant' ),
                                    'sparingly' => __( 'Sparingly', '9w-ai-assistant' ),
                                    'freely'    => __( 'Freely', '9w-ai-assistant' ),
                                ];
                                foreach ( $emoji_options as $value => $label ) :
                                ?>
                                    <label class="nwai-radio-label">
                                        <input type="radio" name="9w_ai_style_settings[emoji_usage]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $emoji_usage, $value ); ?>>
                                        <?php echo esc_html( $label ); ?>
                                    </label><br>
                                <?php endforeach; ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Exclamation marks', '9w-ai-assistant' ); ?></th>
                            <td>
                                <?php
                                $exclamation_options = [
                                    'yes'    => __( 'Yes', '9w-ai-assistant' ),
                                    'rarely' => __( 'Rarely', '9w-ai-assistant' ),
                                    'never'  => __( 'Never', '9w-ai-assistant' ),
                                ];
                                foreach ( $exclamation_options as $value => $label ) :
                                ?>
                                    <label class="nwai-radio-label">
                                        <input type="radio" name="9w_ai_style_settings[exclamation_marks]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $exclamation, $value ); ?>>
                                        <?php echo esc_html( $label ); ?>
                                    </label><br>
                                <?php endforeach; ?>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="nwai-section">
                    <h2><?php esc_html_e( 'Per Post Type Style (optional)', '9w-ai-assistant' ); ?></h2>

                    <?php
                    $modifier_options = [
                        'default'             => __( 'Use default style', '9w-ai-assistant' ),
                        'more_formal'         => __( 'More formal', '9w-ai-assistant' ),
                        'more_casual'         => __( 'More casual', '9w-ai-assistant' ),
                        'more_enthusiastic'   => __( 'More enthusiastic', '9w-ai-assistant' ),
                        'more_concise'        => __( 'More concise', '9w-ai-assistant' ),
                    ];
                    ?>

                    <table class="form-table">
                        <?php foreach ( $post_types as $pt_slug => $pt_label ) :
                            $pt_override     = $overrides[ $pt_slug ] ?? [];
                            $pt_modifier     = $pt_override['style_modifier'] ?? 'default';
                            $pt_instructions = $pt_override['instructions'] ?? '';
                        ?>
                            <tr>
                                <th scope="row"><?php echo esc_html( $pt_label ); ?></th>
                                <td>
                                    <select name="9w_ai_style_settings[post_type_overrides][<?php echo esc_attr( $pt_slug ); ?>][style_modifier]">
                                        <?php foreach ( $modifier_options as $val => $lbl ) : ?>
                                            <option value="<?php echo esc_attr( $val ); ?>" <?php selected( $pt_modifier, $val ); ?>><?php echo esc_html( $lbl ); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="text"
                                           name="9w_ai_style_settings[post_type_overrides][<?php echo esc_attr( $pt_slug ); ?>][instructions]"
                                           value="<?php echo esc_attr( $pt_instructions ); ?>"
                                           class="regular-text"
                                           placeholder="<?php esc_attr_e( 'Custom instructions for this post type...', '9w-ai-assistant' ); ?>">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </div>

                <?php submit_button( __( 'Save Style Settings', '9w-ai-assistant' ) ); ?>
            </form>

            <script>
            jQuery(function($) {
                var $btn = $('#nwai-analyze-btn');
                var $status = $('#nwai-analyze-status');
                var $spinner = $('#nwai-analyze-spinner');
                var $result = $('#nwai-analyze-result');

                $btn.on('click', function() {
                    $btn.prop('disabled', true);
                    $spinner.addClass('is-active');
                    $status.text('<?php echo esc_js( __( 'Analyzing...', '9w-ai-assistant' ) ); ?>');
                    $result.html('');

                    $.post(ajaxurl, {
                        action: '9w_ai_analyze_style',
                        nonce: '<?php echo esc_js( wp_create_nonce( '9w_ai_nonce' ) ); ?>'
                    }, function(response) {
                        $btn.prop('disabled', false);
                        $spinner.removeClass('is-active');

                        if (response.success) {
                            $status.text('<?php echo esc_js( __( 'Last analyzed:', '9w-ai-assistant' ) ); ?> ' + response.data.analyzed_at);
                            $result.html('<div class="notice notice-success inline"><p><?php echo esc_js( __( 'Style analysis complete! Reload the page to see the preview and enable learned/blend modes.', '9w-ai-assistant' ) ); ?></p></div>');
                        } else {
                            $status.text('<?php echo esc_js( __( 'Analysis failed.', '9w-ai-assistant' ) ); ?>');
                            $result.html('<div class="notice notice-error inline"><p>' + (response.data?.message || '<?php echo esc_js( __( 'An error occurred.', '9w-ai-assistant' ) ); ?>') + '</p></div>');
                        }
                    }).fail(function() {
                        $btn.prop('disabled', false);
                        $spinner.removeClass('is-active');
                        $status.text('<?php echo esc_js( __( 'Analysis failed.', '9w-ai-assistant' ) ); ?>');
                    });
                });
            });
            </script>

        <?php elseif ( 'spell-checker' === $active_tab ) : ?>
            <!-- ═══ SPELL CHECKER TAB ═══ -->
            <?php
            $spell_settings    = get_option( '9w_ai_spell_checker_settings', [] );
            $custom_dictionary = get_option( '9w_ai_custom_dictionary', [] );
            $spell_enabled     = $spell_settings['enabled'] ?? true;
            $scan_frequency    = $spell_settings['scan_frequency'] ?? 'weekly';
            $scan_post_types   = $spell_settings['post_types'] ?? [];
            $ignored_urls      = $spell_settings['ignored_urls'] ?? [];
            $all_post_types    = \NWAI\Settings::get_public_post_types();

            $scheduler   = new \NWAI\Spell_Checker\Scheduler();
            $scan_status = $scheduler->get_scan_status();
            ?>

            <form method="post" action="options.php">
                <?php settings_fields( '9w_ai_spell_group' ); ?>

                <div class="nwai-section">
                    <label class="nwai-toggle-label">
                        <input type="hidden" name="9w_ai_spell_checker_settings[enabled]" value="0">
                        <input type="checkbox" name="9w_ai_spell_checker_settings[enabled]" value="1" <?php checked( $spell_enabled ); ?>>
                        <?php esc_html_e( 'Enable Spell Checker', '9w-ai-assistant' ); ?>
                    </label>
                </div>

                <?php
                // Diagnostic: check spell-check engine availability.
                $has_ai_provider = false;
                $ai_providers    = get_option( '9w_ai_provider_settings', [] );
                $ai_enabled      = $ai_providers['enabled'] ?? [];
                $ai_keys         = $ai_providers['keys'] ?? [];
                foreach ( $ai_enabled as $pid ) {
                    if ( 'mock' === $pid || ! empty( $ai_keys[ $pid ] ) ) {
                        $has_ai_provider = true;
                        break;
                    }
                }
                $has_pspell = function_exists( 'pspell_new' );
                ?>

                <div class="nwai-spell-diagnostic">
                    <h3><?php esc_html_e( 'Spell-Check Engine Status', '9w-ai-assistant' ); ?></h3>
                    <table class="nwai-spell-diagnostic-table">
                        <tr>
                            <td><?php esc_html_e( 'AI Provider', '9w-ai-assistant' ); ?></td>
                            <td>
                                <?php if ( $has_ai_provider ) : ?>
                                    <span class="nwai-status nwai-status-ok"><?php esc_html_e( 'Available', '9w-ai-assistant' ); ?></span>
                                    <span class="description"><?php esc_html_e( 'Spelling, grammar, and punctuation checks', '9w-ai-assistant' ); ?></span>
                                <?php else : ?>
                                    <span class="nwai-status nwai-status-off"><?php esc_html_e( 'Not configured', '9w-ai-assistant' ); ?></span>
                                    <span class="description">
                                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=9w-ai-assistant&tab=ai-providers' ) ); ?>"><?php esc_html_e( 'Configure a provider', '9w-ai-assistant' ); ?></a>
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <td><?php esc_html_e( 'PHP pspell', '9w-ai-assistant' ); ?></td>
                            <td>
                                <?php if ( $has_pspell ) : ?>
                                    <span class="nwai-status nwai-status-ok"><?php esc_html_e( 'Available', '9w-ai-assistant' ); ?></span>
                                    <span class="description"><?php esc_html_e( 'Used as fallback for basic spelling checks when AI is unavailable', '9w-ai-assistant' ); ?></span>
                                <?php else : ?>
                                    <span class="nwai-status nwai-status-off"><?php esc_html_e( 'Not installed', '9w-ai-assistant' ); ?></span>
                                    <span class="description"><?php esc_html_e( 'Optional fallback — spelling only, no grammar. Removed from PHP 8.4 core (available via PECL).', '9w-ai-assistant' ); ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </table>

                    <?php if ( ! $has_ai_provider && ! $has_pspell ) : ?>
                        <div class="notice notice-warning inline nwai-spell-diagnostic-warning">
                            <p>
                                <?php
                                printf(
                                    /* translators: %s: link to AI Providers tab */
                                    esc_html__( 'No spell-check engine is available. Please %s with an API key to enable spell checking.', '9w-ai-assistant' ),
                                    '<a href="' . esc_url( admin_url( 'admin.php?page=9w-ai-assistant&tab=ai-providers' ) ) . '">' . esc_html__( 'configure an AI provider', '9w-ai-assistant' ) . '</a>'
                                );
                                ?>
                            </p>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="nwai-spell-settings-body<?php echo $spell_enabled ? '' : ' nwai-disabled-section'; ?>">

                <div class="nwai-section">
                    <h2><?php esc_html_e( 'Scan Settings', '9w-ai-assistant' ); ?></h2>
                    <p class="description"><?php esc_html_e( 'Configure how the spell checker crawls and checks your site content.', '9w-ai-assistant' ); ?></p>

                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Scan frequency', '9w-ai-assistant' ); ?></th>
                            <td>
                                <?php
                                $freq_options = [
                                    'daily'   => __( 'Daily', '9w-ai-assistant' ),
                                    'weekly'  => __( 'Weekly', '9w-ai-assistant' ),
                                    'monthly' => __( 'Monthly', '9w-ai-assistant' ),
                                    'manual'  => __( 'Manual only', '9w-ai-assistant' ),
                                ];
                                foreach ( $freq_options as $value => $label ) :
                                ?>
                                    <label class="nwai-radio-label">
                                        <input type="radio" name="9w_ai_spell_checker_settings[scan_frequency]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $scan_frequency, $value ); ?>>
                                        <?php echo esc_html( $label ); ?>
                                    </label><br>
                                <?php endforeach; ?>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><?php esc_html_e( 'Post types to scan', '9w-ai-assistant' ); ?></th>
                            <td>
                                <?php foreach ( $all_post_types as $pt_slug => $pt_label ) : ?>
                                    <label class="nwai-radio-label">
                                        <input type="checkbox"
                                               name="9w_ai_spell_checker_settings[post_types][]"
                                               value="<?php echo esc_attr( $pt_slug ); ?>"
                                               <?php checked( empty( $scan_post_types ) || in_array( $pt_slug, $scan_post_types, true ) ); ?>>
                                        <?php echo esc_html( $pt_label ); ?>
                                    </label><br>
                                <?php endforeach; ?>
                                <p class="description"><?php esc_html_e( 'If none are selected, all public post types will be scanned.', '9w-ai-assistant' ); ?></p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row">
                                <label for="nwai-ignored-urls"><?php esc_html_e( 'Ignored URLs', '9w-ai-assistant' ); ?></label>
                            </th>
                            <td>
                                <textarea id="nwai-ignored-urls"
                                          name="9w_ai_spell_checker_settings[ignored_urls_raw]"
                                          rows="4"
                                          class="large-text"
                                          placeholder="<?php esc_attr_e( 'One URL per line. Supports * wildcards.', '9w-ai-assistant' ); ?>"><?php echo esc_textarea( implode( "\n", $ignored_urls ) ); ?></textarea>
                                <p class="description"><?php esc_html_e( 'Pages matching these URLs will be skipped during scanning.', '9w-ai-assistant' ); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="nwai-section">
                    <h2><?php esc_html_e( 'Scan Status', '9w-ai-assistant' ); ?></h2>

                    <div class="nwai-spell-header">
                        <?php if ( $scan_status['in_progress'] ) :
                            $pct = $scan_status['total_urls'] > 0
                                ? round( $scan_status['current_offset'] / $scan_status['total_urls'] * 100 )
                                : 0;
                        ?>
                            <div class="nwai-spell-progress-wrap">
                                <span class="nwai-spell-status nwai-spell-scanning" data-offset="<?php echo (int) $scan_status['current_offset']; ?>" data-total="<?php echo (int) $scan_status['total_urls']; ?>">
                                    <?php printf(
                                        esc_html__( 'Scanning page %1$d of %2$d (%3$d%%)', '9w-ai-assistant' ),
                                        $scan_status['current_offset'],
                                        $scan_status['total_urls'],
                                        $pct
                                    ); ?>
                                </span>
                                <div class="nwai-spell-progress-bar"><div class="nwai-spell-progress-fill" style="width:<?php echo $pct; ?>%"></div></div>
                            </div>
                        <?php else : ?>
                            <?php
                            $parts = [];
                            if ( $scan_status['last_complete'] ) {
                                $parts[] = sprintf(
                                    __( 'Last scan: %s', '9w-ai-assistant' ),
                                    wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $scan_status['last_complete'] ) )
                                );
                            }
                            if ( $scan_status['pages_scanned'] > 0 ) {
                                $parts[] = sprintf(
                                    __( '%d pages scanned', '9w-ai-assistant' ),
                                    $scan_status['pages_scanned']
                                );
                            }
                            if ( $scan_status['next_scheduled'] ) {
                                $parts[] = sprintf(
                                    __( 'Next: %s', '9w-ai-assistant' ),
                                    wp_date( get_option( 'date_format' ), $scan_status['next_scheduled'] )
                                );
                            }
                            if ( ! empty( $parts ) ) {
                                echo '<span class="nwai-spell-status">' . esc_html( implode( '  •  ', $parts ) ) . '</span>';
                            } elseif ( ! $scan_status['last_complete'] ) {
                                echo '<span class="nwai-spell-status">' . esc_html__( 'No scan has been run yet.', '9w-ai-assistant' ) . '</span>';
                            }
                            ?>
                        <?php endif; ?>

                        <button type="button" class="button nwai-spell-run-scan"<?php echo $scan_status['in_progress'] ? ' disabled' : ''; ?>>
                            <?php esc_html_e( 'Run Scan Now', '9w-ai-assistant' ); ?>
                        </button>
                    </div>
                </div>

                <div class="nwai-section">
                    <h2><?php esc_html_e( 'Custom Dictionary', '9w-ai-assistant' ); ?></h2>
                    <p class="description"><?php esc_html_e( 'Words added here will never be flagged as spelling errors. Add words manually below, or via the "Add to dictionary" button on the dashboard widget.', '9w-ai-assistant' ); ?></p>

                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label><?php esc_html_e( 'Add word', '9w-ai-assistant' ); ?></label>
                            </th>
                            <td>
                                <div class="nwai-dict-add-row">
                                    <input type="text" id="nwai-dict-add-word" class="regular-text" placeholder="<?php esc_attr_e( 'Enter word...', '9w-ai-assistant' ); ?>">
                                    <button type="button" id="nwai-dict-add-btn" class="button"><?php esc_html_e( 'Add', '9w-ai-assistant' ); ?></button>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label><?php esc_html_e( 'Dictionary words', '9w-ai-assistant' ); ?></label>
                            </th>
                            <td>
                                <?php if ( ! empty( $custom_dictionary ) ) : ?>
                                    <div class="nwai-dictionary-list" style="margin-bottom: 12px;">
                                        <?php foreach ( $custom_dictionary as $word => $lang ) : ?>
                                            <span class="nwai-dictionary-word">
                                                <?php echo esc_html( $word ); ?>
                                                <input type="hidden" name="9w_ai_custom_dictionary[<?php echo esc_attr( $word ); ?>]" value="all">
                                                <button type="button" class="nwai-dict-remove" title="<?php esc_attr_e( 'Remove', '9w-ai-assistant' ); ?>">&times;</button>
                                            </span>
                                        <?php endforeach; ?>
                                        <button type="button" id="nwai-dict-clear" class="nwai-dict-clear-btn"><?php esc_html_e( 'Clear all', '9w-ai-assistant' ); ?></button>
                                    </div>
                                <?php else : ?>
                                    <p class="description" id="nwai-dict-no-words"><?php esc_html_e( 'No custom dictionary words yet.', '9w-ai-assistant' ); ?></p>
                                <?php endif; ?>

                                <div class="nwai-dict-io-row">
                                    <button type="button" id="nwai-dict-export" class="button"><?php esc_html_e( 'Export', '9w-ai-assistant' ); ?></button>
                                    <button type="button" id="nwai-dict-import-btn" class="button"><?php esc_html_e( 'Import', '9w-ai-assistant' ); ?></button>
                                    <input type="file" id="nwai-dict-import-file" accept=".txt,.csv" style="display:none;">
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>

                </div><!-- .nwai-spell-settings-body -->

                <?php submit_button( __( 'Save Spell Checker Settings', '9w-ai-assistant' ) ); ?>
            </form>

            <script>
            jQuery(function($) {
                var $toggle = $('input[name="9w_ai_spell_checker_settings[enabled]"][type="checkbox"]');
                var $body   = $('.nwai-spell-settings-body');
                $toggle.on('change', function() {
                    $body.toggleClass('nwai-disabled-section', !this.checked);
                });
            });
            </script>

        <?php elseif ( 'usage' === $active_tab ) : ?>
            <!-- ═══ USAGE & STATS TAB ═══ -->
            <?php
            $router     = new \NWAI\AI_Router();
            $all_status = $router->get_all_status();
            $usage_data = get_option( '9w_ai_provider_usage', [] );
            $today      = gmdate( 'Y-m-d' );
            ?>

            <div class="nwai-section">
                <h2><?php esc_html_e( 'Provider Status', '9w-ai-assistant' ); ?></h2>
                <p class="description"><?php esc_html_e( 'Real-time status and rate limit information for each AI provider.', '9w-ai-assistant' ); ?></p>

                <table class="widefat nwai-usage-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'Provider', '9w-ai-assistant' ); ?></th>
                            <th><?php esc_html_e( 'Status', '9w-ai-assistant' ); ?></th>
                            <th><?php esc_html_e( 'Calls Today', '9w-ai-assistant' ); ?></th>
                            <th><?php esc_html_e( 'Daily Limit', '9w-ai-assistant' ); ?></th>
                            <th><?php esc_html_e( 'Requests/min', '9w-ai-assistant' ); ?></th>
                            <th><?php esc_html_e( 'Last Call', '9w-ai-assistant' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $all_status as $id => $info ) :
                            $provider_usage = $usage_data[ $id ] ?? [];
                            $calls_today    = ( ( $provider_usage['date'] ?? '' ) === $today ) ? ( $provider_usage['calls_today'] ?? 0 ) : 0;
                            $last_call      = $provider_usage['last_call'] ?? 0;
                            $rate_limit     = $info['rate_limit'] ?? [];
                        ?>
                            <tr>
                                <td><strong><?php echo esc_html( $info['name'] ); ?></strong></td>
                                <td>
                                    <?php if ( ! $info['enabled'] ) : ?>
                                        <span class="nwai-status nwai-status-off"><?php esc_html_e( 'Disabled', '9w-ai-assistant' ); ?></span>
                                    <?php elseif ( ! $info['has_key'] ) : ?>
                                        <span class="nwai-status nwai-status-warn"><?php esc_html_e( 'No key', '9w-ai-assistant' ); ?></span>
                                    <?php elseif ( $rate_limit['is_rate_limited'] ?? false ) : ?>
                                        <span class="nwai-status nwai-status-warn"><?php esc_html_e( 'Rate limited', '9w-ai-assistant' ); ?></span>
                                    <?php elseif ( $info['available'] ) : ?>
                                        <span class="nwai-status nwai-status-ok"><?php esc_html_e( 'Available', '9w-ai-assistant' ); ?></span>
                                    <?php else : ?>
                                        <span class="nwai-status nwai-status-off"><?php esc_html_e( 'Unavailable', '9w-ai-assistant' ); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html( number_format_i18n( $calls_today ) ); ?></td>
                                <td><?php echo esc_html( number_format_i18n( $rate_limit['calls_limit'] ?? 0 ) ); ?></td>
                                <td>
                                    <?php
                                    $rpm_used = ( $rate_limit['rpm_limit'] ?? 0 ) - ( $rate_limit['rpm_remaining'] ?? 0 );
                                    echo esc_html( $rpm_used . ' / ' . ( $rate_limit['rpm_limit'] ?? 0 ) );
                                    ?>
                                </td>
                                <td>
                                    <?php
                                    if ( $last_call ) {
                                        $diff = time() - $last_call;
                                        if ( $diff < 60 ) {
                                            echo esc_html( sprintf( __( '%ds ago', '9w-ai-assistant' ), $diff ) );
                                        } elseif ( $diff < 3600 ) {
                                            echo esc_html( sprintf( __( '%dm ago', '9w-ai-assistant' ), (int) ( $diff / 60 ) ) );
                                        } elseif ( $diff < 86400 ) {
                                            echo esc_html( sprintf( __( '%dh ago', '9w-ai-assistant' ), (int) ( $diff / 3600 ) ) );
                                        } else {
                                            echo esc_html( gmdate( 'Y-m-d H:i', $last_call ) );
                                        }
                                    } else {
                                        echo '—';
                                    }
                                    ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="nwai-section">
                <h2><?php esc_html_e( 'Usage Summary', '9w-ai-assistant' ); ?></h2>
                <p class="description">
                    <?php
                    $total_today = 0;
                    foreach ( $usage_data as $id => $data ) {
                        if ( ( $data['date'] ?? '' ) === $today ) {
                            $total_today += ( $data['calls_today'] ?? 0 );
                        }
                    }
                    printf(
                        /* translators: %d: total number of calls */
                        esc_html__( 'Total API calls today: %d', '9w-ai-assistant' ),
                        $total_today
                    );
                    ?>
                </p>
            </div>

        <?php endif; ?>

    </div>
</div>
