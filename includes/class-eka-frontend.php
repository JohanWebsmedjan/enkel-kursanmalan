<?php
if (!defined('ABSPATH')) exit;

/** Publika sidor: kurslistor, kurssida med samarbetspartner och informationssidor, anmälan, tacksida och avregistrering. */
final class EKA_Frontend {

    public static function init() {
        add_shortcode('enkel_kurslista', [__CLASS__, 'course_list_shortcode']);
        add_shortcode('enkel_kursdatumlista', [__CLASS__, 'course_date_list_shortcode']);
        add_filter('the_content', [__CLASS__, 'thanks_box'], 8);
        add_filter('the_content', [__CLASS__, 'course_content']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'assets']);
        add_action('admin_post_nopriv_eka_register', [__CLASS__, 'handle_registration']);
        add_action('admin_post_eka_register', [__CLASS__, 'handle_registration']);
        add_action('admin_post_nopriv_eka_unsubscribe', [__CLASS__, 'handle_unsubscribe']);
        add_action('admin_post_eka_unsubscribe', [__CLASS__, 'handle_unsubscribe']);
    }

    public static function assets() {
        wp_enqueue_style('eka-style', EKA_URL . 'assets/eka.css', [], EKA_VERSION);
        if (is_singular('eka_course')) wp_enqueue_script('eka-front', EKA_URL . 'assets/eka-front.js', [], EKA_VERSION, true);
    }

    private static function course_query($atts) {
        $atts = shortcode_atts(['kategori' => ''], $atts);
        $args = ['post_type' => 'eka_course', 'posts_per_page' => -1, 'post_status' => 'publish', 'orderby' => 'title', 'order' => 'ASC'];
        if ($atts['kategori'] !== '') $args['tax_query'] = [['taxonomy' => 'eka_category', 'field' => 'slug', 'terms' => array_map('trim', explode(',', $atts['kategori']))]];
        return new WP_Query($args);
    }

    /* ---------------- Shortcodes ---------------- */

    /**
     * [enkel_kurslista]: en rad per kurs med kursens nästa tillfälle, i datumordning.
     * Ser ut exakt som datumlistan (datum överst, kursnamn under), men varje kurs visas bara en gång.
     */
    public static function course_list_shortcode($atts) {
        $q = self::course_query($atts);
        $items = [];
        while ($q->have_posts()) { $q->the_post();
            // Nästa tillfälle med lediga platser. Är alla fullbokade visas det första, märkt Fullbokat.
            $upcoming = EKA_Core::upcoming_sessions(get_the_ID());
            $next = null;
            foreach ($upcoming as $s) if (EKA_Core::seats_left(get_the_ID(), $s) > 0) { $next = $s; break; }
            $full = !$next && $upcoming;
            if ($full) $next = $upcoming[0];
            $items[] = [
                'sort' => $next ? EKA_Core::session_start($next)->getTimestamp() : PHP_INT_MAX, // kurser utan datum sist
                'url' => get_permalink(),
                'heading' => $next ? self::date_time($next) : 'Inga kommande tillfällen',
                'details' => get_the_title(),
                'full' => $full,
            ];
        } wp_reset_postdata();
        usort($items, function($a, $b) { return $a['sort'] <=> $b['sort'] ?: strcmp($a['details'], $b['details']); });
        return self::list_html($items, 'Det finns inga kurser just nu.');
    }

    /** [enkel_kursdatumlista]: en rad per kommande kurstillfälle, i datumordning. */
    public static function course_date_list_shortcode($atts) {
        $q = self::course_query($atts);
        $items = [];
        while ($q->have_posts()) { $q->the_post(); foreach (EKA_Core::upcoming_sessions(get_the_ID()) as $s) {
            $items[] = ['sort' => EKA_Core::session_start($s)->getTimestamp(), 'url' => get_permalink(), 'heading' => self::date_time($s), 'details' => get_the_title(), 'full' => EKA_Core::seats_left(get_the_ID(), $s) === 0];
        }} wp_reset_postdata();
        usort($items, function($a, $b) { return $a['sort'] <=> $b['sort'] ?: strcmp($a['details'], $b['details']); });
        return self::list_html($items, 'Det finns inga kommande kurstillfällen just nu.');
    }

    private static function date_time($session) {
        return wp_date(get_option('date_format'), strtotime($session['date'])) . ', ' . $session['start'];
    }

    /** Gemensam layout för kurslistorna: ruta med kalenderikon, fet rad och en rad under. */
    private static function list_html($items, $empty) {
        $html = '<div class="eka-date-list">';
        if (!$items) $html .= '<p>' . esc_html($empty) . '</p>';
        foreach ($items as $item) {
            $full = !empty($item['full']);
            $html .= '<a class="eka-date-item' . ($full ? ' eka-is-full' : '') . '" href="' . esc_url($item['url']) . '"><span class="eka-calendar-icon" aria-hidden="true"><span></span></span>'
                . '<span><strong>' . esc_html($item['heading']) . '</strong><small>' . esc_html($item['details']) . '</small></span>'
                . ($full ? '<span class="eka-full-badge">Fullbokat</span>' : '') . '</a>';
        }
        return $html . '</div>';
    }

    /* ---------------- Kurssidan ---------------- */

    public static function course_content($content) {
        if (!is_singular('eka_course') || !in_the_loop() || !is_main_query()) return $content;
        $course_id = get_the_ID();
        if (EKA_Display::page_for($course_id)) return $content; // visningssidan placerar delarna med [enkel_kurs]
        return $content . self::partners_html($course_id) . self::info_pages_html($course_id) . self::form_html($course_id);
    }

    public static function partners_html($course_id) {
        $partners = EKA_Core::partners($course_id);
        if (!$partners) return '';
        $html = '<section class="eka-partners"><h2>I samarbete med</h2><ul>';
        foreach ($partners as $p) {
            $inner = !empty($p['logo_id']) ? wp_get_attachment_image((int) $p['logo_id'], 'medium', false, ['alt' => $p['name'], 'loading' => 'lazy']) : '';
            if ($inner === '') $inner = '<span class="eka-partner-name">' . esc_html($p['name']) . '</span>';
            $html .= '<li>' . (!empty($p['url']) ? '<a href="' . esc_url($p['url']) . '" target="_blank" rel="noopener">' . $inner . '</a>' : $inner) . '</li>';
        }
        return $html . '</ul></section>';
    }

    public static function info_pages_html($course_id) {
        $links = EKA_Core::info_pages($course_id);
        if (!$links) return '';
        $html = '<section class="eka-info-pages"><h2>Bra att veta</h2><ul>';
        foreach ($links as $l) $html .= '<li><a href="' . esc_url($l['url']) . '">' . esc_html($l['label']) . '</a></li>';
        return $html . '</ul></section>';
    }

    private static function participant_row($i, $nr) { ?>
        <fieldset class="eka-participant"><legend>Deltagare <?php echo esc_html($nr); ?></legend>
        <label>Namn<input name="eka_participants[<?php echo esc_attr($i); ?>][name]" required></label>
        <label>Personnummer<input name="eka_participants[<?php echo esc_attr($i); ?>][pnr]" placeholder="ÅÅÅÅMMDD-NNNN" inputmode="numeric" pattern="[0-9]{6,8}[-+]?[0-9]{4}" required></label>
        </fieldset>
    <?php }

    public static function form_html($course_id) {
        $price = (float) get_post_meta($course_id, '_eka_price', true);
        $sessions = EKA_Core::upcoming_sessions($course_id);
        $percent = EKA_Core::deposit_percent($course_id);
        $pnr = EKA_Core::requires_personal_number($course_id);
        ob_start(); ?>
        <section class="eka-registration" id="anmalan"><h2>Anmälan</h2>
        <p><strong>Kostnad:</strong> <?php echo esc_html(EKA_Core::money($price)); ?> kr per deltagare.
        <?php if ($price > 0): ?><?php echo $percent >= 100 ? 'Hela kursavgiften betalas via Swish vid anmälan.' : esc_html(sprintf('Vid anmälan betalas en föranmälningsavgift på %s %% via Swish.', rtrim(rtrim(number_format($percent, 1, ',', ''), '0'), ','))); ?><?php endif; ?></p>
        <?php $all_full = $sessions && !array_filter($sessions, function($s) use ($course_id) { return EKA_Core::seats_left($course_id, $s) > 0; }); ?>
        <?php if (!$sessions): ?><p>Det finns inga bokningsbara kurstillfällen just nu.</p><?php elseif ($all_full): ?><p class="eka-full-notice"><strong>Fullbokat.</strong> Alla kurstillfällen är fullbokade.</p><?php else: ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="eka-form"<?php echo $pnr ? ' data-pnr="1"' : ''; ?>>
        <input type="hidden" name="action" value="eka_register"><input type="hidden" name="course_id" value="<?php echo (int) $course_id; ?>"><?php wp_nonce_field('eka_register_' . $course_id, 'eka_nonce'); ?>
        <?php if (count($sessions) === 1): $only = $sessions[0]; $only_left = EKA_Core::seats_left($course_id, $only); ?>
        <div class="eka-single-session"><span class="eka-label">Kurstillfälle</span><strong><?php echo esc_html(EKA_Core::session_label($only)); ?></strong> <span><?php echo esc_html($only_left . ' platser kvar'); ?></span>
        <input type="hidden" name="session" value="<?php echo esc_attr(EKA_Core::session_key($only)); ?>" data-left="<?php echo (int) $only_left; ?>"></div>
        <?php else: ?>
        <label>Kurstillfälle<select name="session" required><option value="">Välj ett tillfälle</option><?php foreach ($sessions as $s): $key = EKA_Core::session_key($s); $left = max(0, (int) $s['max'] - EKA_Core::booked_count($course_id, $key)); ?><option value="<?php echo esc_attr($key); ?>" data-left="<?php echo (int) $left; ?>" <?php disabled($left, 0); ?>><?php echo esc_html(EKA_Core::session_label($s) . ($left ? ' – ' . $left . ' platser kvar' : ' – Fullbokad')); ?></option><?php endforeach; ?></select></label>
        <?php endif; ?>
        <fieldset class="eka-contact"><legend>Kontaktperson</legend>
        <label>Namn<input name="name" autocomplete="name" required></label><label>E-post<input type="email" name="email" autocomplete="email" required></label><label>Telefon<input type="tel" name="phone" autocomplete="tel" required></label>
        <?php $address_mode = EKA_Core::address_mode($course_id); if ($address_mode !== 'none'): $req = $address_mode === 'required' ? ' required' : ''; $opt = $req ? '' : ' <small>(frivilligt)</small>'; ?>
        <label>Adress<?php echo $opt; ?><input name="address" autocomplete="street-address"<?php echo $req; ?>></label>
        <div class="eka-postal"><label>Postnummer<?php echo $opt; ?><input name="postcode" autocomplete="postal-code" inputmode="numeric" pattern="\d{3}\s?\d{2}" placeholder="123 45"<?php echo $req; ?>></label><label>Ort<?php echo $opt; ?><input name="city" autocomplete="address-level2"<?php echo $req; ?>></label></div>
        <?php endif; ?>
        </fieldset>
        <label>Antal deltagare<input type="number" name="participants" value="1" min="1" max="<?php echo (int) EKA_Core::MAX_PARTICIPANTS; ?>" required></label>
        <?php if ($pnr): ?>
        <div class="eka-participants"><?php self::participant_row(0, 1); ?></div>
        <template class="eka-participant-template"><?php self::participant_row('__I__', '__NR__'); ?></template>
        <p class="eka-hint">Personnummer behövs för den här kursen och hanteras konfidentiellt.</p>
        <?php endif; ?>
        <label class="eka-check"><input type="checkbox" name="newsletter" value="1"> Jag vill gärna få information om kommande kurser.</label>
        <label class="eka-check"><input type="checkbox" name="privacy" value="1" required> Jag godkänner att uppgifterna sparas för att hantera anmälan.</label>
        <button class="eka-button" type="submit">Skicka anmälan</button></form><?php endif; ?></section>
        <?php return ob_get_clean();
    }

    /* ---------------- Anmälan ---------------- */

    private static function fail($message) {
        wp_die(esc_html($message) . '<p><a href="javascript:history.back()">← Tillbaka till formuläret</a></p>', 'Anmälan kunde inte skickas', ['response' => 400]);
    }

    public static function handle_registration() {
        $course_id = absint($_POST['course_id'] ?? 0);
        if (!$course_id || get_post_type($course_id) !== 'eka_course' || get_post_status($course_id) !== 'publish' || !isset($_POST['eka_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['eka_nonce'])), 'eka_register_' . $course_id)) self::fail('Ogiltig förfrågan. Ladda om sidan och försök igen.');
        if (empty($_POST['privacy'])) self::fail('Du måste godkänna hanteringen av personuppgifter.');

        $result = EKA_Registration::create($course_id, EKA_Registration::input_from_post());
        if (is_wp_error($result)) self::fail($result->get_error_message());
        $reg = $result['reg'];

        wp_safe_redirect(add_query_arg(['eka_thanks' => 1, 'ref' => $reg['payment_reference']], get_permalink($course_id)) . '#eka-tack');
        exit;
    }

    public static function handle_unsubscribe() {
        global $wpdb;
        $token = sanitize_key(wp_unslash($_GET['token'] ?? ''));
        $t = EKA_DB::table('subscribers');
        $row = $token ? $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE token=%s", $token)) : null;
        if (!$row) wp_die('Länken är ogiltig eller har redan använts.', 'Avsluta prenumeration', ['response' => 404]);
        $wpdb->update($t, ['status' => 'unsubscribed', 'newsletter' => 0, 'updated_at' => current_time('mysql')], ['id' => $row->id], ['%s', '%d', '%s'], ['%d']);
        wp_die(esc_html(sprintf('%s är nu borttagen från maillistan för %s.', $row->email, get_the_title($row->course_id))) . '<p><a href="' . esc_url(home_url('/')) . '">Till webbplatsen</a></p>', 'Prenumerationen är avslutad', ['response' => 200]);
    }

    /* ---------------- Tacksida med Swish ---------------- */

    public static function thanks_box($content) {
        if (!is_singular('eka_course') || empty($_GET['eka_thanks']) || !in_the_loop() || !is_main_query()) return $content;
        if (EKA_Display::page_for(get_the_ID())) return $content; // visas av [enkel_kurs] på visningssidan
        return self::thanks_html(get_the_ID()) . $content;
    }

    /** Tackrutan med Swish efter en anmälan, eller tom sträng om sidan inte öppnats från en anmälan. */
    public static function thanks_html($course_id) {
        if (empty($_GET['eka_thanks'])) return '';
        $ref = sanitize_text_field(wp_unslash($_GET['ref'] ?? ''));
        global $wpdb;
        $reg = $wpdb->get_row($wpdb->prepare('SELECT deposit_amount, total_amount FROM ' . EKA_DB::table('registrations') . ' WHERE payment_reference=%s AND course_id=%d', $ref, $course_id));
        if (!$reg) return '';
        $amount = (float) $reg->deposit_amount;
        $full = $amount >= (float) $reg->total_amount;
        $swish = (string) get_option('eka_swish_number');
        $digits = preg_replace('/\D/', '', $swish);

        $box = '<div class="eka-success" id="eka-tack"><h2>Tack för din anmälan!</h2>';
        if ($amount > 0 && $digits !== '') {
            $box .= '<p>Swisha <strong>' . esc_html(EKA_Core::money($amount)) . ' kr</strong> ' . ($full ? '(hela kursavgiften)' : 'i föranmälningsavgift') . ' till <strong>' . esc_html($swish) . '</strong>.</p>';
            $box .= '<p>Ange referensen <strong>' . esc_html($ref) . '</strong> som meddelande.</p>';
            $box .= '<div class="eka-swish"><a class="eka-button eka-swish-link" href="' . esc_url(self::swish_link($digits, $amount, $ref), ['swish']) . '">Öppna Swish</a>';
            $qr = self::swish_qr($digits, $amount, $ref);
            if ($qr) $box .= '<figure class="eka-swish-qr"><img src="data:image/png;base64,' . esc_attr($qr) . '" width="220" height="220" alt="QR-kod för Swish-betalning"><figcaption>Skanna med Swish-appen</figcaption></figure>';
            $box .= '</div>';
        }
        $box .= '<p>En bekräftelse har skickats via e-post.</p></div>';
        return $box;
    }

    /** Länk som öppnar Swish-appen med mottagare, belopp och meddelande ifyllda. */
    private static function swish_link($number, $amount, $ref) {
        $data = ['version' => 1, 'payee' => ['value' => $number], 'amount' => ['value' => round($amount, 2)], 'message' => ['value' => $ref, 'editable' => false]];
        return 'swish://payment?data=' . rawurlencode(wp_json_encode($data));
    }

    /** Hämtar en förifylld QR-kod från Swish (cachas). Returnerar base64-PNG eller tom sträng. */
    private static function swish_qr($number, $amount, $ref) {
        $payload = ['format' => 'png', 'size' => 300, 'payee' => ['value' => $number, 'editable' => false], 'amount' => ['value' => round($amount, 2), 'editable' => false], 'message' => ['value' => $ref, 'editable' => false]];
        $cache_key = 'eka_qr_' . md5(wp_json_encode($payload));
        $cached = get_transient($cache_key);
        if (is_string($cached) && $cached !== '') return $cached;
        $res = wp_remote_post('https://mpc.getswish.net/qrg-swish/api/v1/prefilled', ['timeout' => 5, 'headers' => ['Content-Type' => 'application/json'], 'body' => wp_json_encode($payload)]);
        if (is_wp_error($res) || (int) wp_remote_retrieve_response_code($res) !== 200) return '';
        $png = wp_remote_retrieve_body($res);
        if (strpos($png, "\x89PNG") !== 0) return '';
        $b64 = base64_encode($png);
        set_transient($cache_key, $b64, MONTH_IN_SECONDS);
        return $b64;
    }
}
