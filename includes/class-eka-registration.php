<?php
if (!defined('ABSPATH')) exit;

/**
 * Skapar en anmälan. Används både av formuläret på kurssidan och av "Ny anmälan" i administrationen,
 * så att kontroller, platslåsning, personnummer, maillista och mail fungerar likadant.
 */
final class EKA_Registration {

    /**
     * @param array $input ['session', 'name', 'email', 'phone', 'address', 'postcode', 'city', 'participants', 'people' => [['name', 'pnr']], 'newsletter']
     * @param array $opts  admin: alla tillfällen, även passerade, och personnummer är frivilliga.
     *                     overbook: tillåt fler än max antal. status: pending eller paid.
     *                     welcome / notify: skicka välkomstmail / avisera kursansvarig.
     * @return array|WP_Error ['reg' => array, 'people' => array, 'id' => int]
     */
    public static function create($course_id, array $input, array $opts = []) {
        $opts = array_merge(['admin' => false, 'overbook' => false, 'status' => 'pending', 'welcome' => true, 'notify' => true], $opts);
        if (!$course_id || get_post_type($course_id) !== 'eka_course') return self::error('Kursen finns inte.');

        $session = (string) ($input['session'] ?? '');
        $selected = null;
        foreach ($opts['admin'] ? EKA_Core::sessions($course_id) : EKA_Core::upcoming_sessions($course_id) as $candidate) {
            if (hash_equals(EKA_Core::session_key($candidate), $session)) { $selected = $candidate; break; }
        }
        if (!$selected) return self::error('Kurstillfället är inte giltigt eller har redan startat.');

        $name = sanitize_text_field($input['name'] ?? '');
        $email = sanitize_email($input['email'] ?? '');
        $phone = sanitize_text_field($input['phone'] ?? '');
        if ($name === '' || !is_email($email) || ($phone === '' && !$opts['admin'])) return self::error('Kontrollera kontaktuppgifterna.');
        $address_mode = EKA_Core::address_mode($course_id);
        $address = $city = $postcode = '';
        if ($address_mode !== 'none') {
            $address = sanitize_text_field($input['address'] ?? '');
            $city = sanitize_text_field($input['city'] ?? '');
            $postcode = EKA_Core::normalize_postcode($input['postcode'] ?? '');
            if ($postcode === false) return self::error('Postnumret ska bestå av fem siffror, till exempel 123 45.');
            if ($address_mode === 'required' && !$opts['admin'] && ($address === '' || $postcode === '' || $city === '')) return self::error('Fyll i adress, postnummer och ort.');
        }
        $participants = min(EKA_Core::MAX_PARTICIPANTS, max(1, absint($input['participants'] ?? 1)));

        $people = [];
        if (EKA_Core::requires_personal_number($course_id)) {
            $seen = [];
            foreach (array_values((array) ($input['people'] ?? [])) as $i => $row) {
                $pname = sanitize_text_field($row['name'] ?? '');
                $raw = sanitize_text_field($row['pnr'] ?? '');
                if ($pname === '' && $raw === '') continue;
                $pnr = $raw === '' && $opts['admin'] ? '' : EKA_Core::normalize_personal_number($raw);
                if ($pname === '' || $pnr === false || $pnr === null || (!$opts['admin'] && !$pnr)) return self::error(sprintf('Kontrollera namn och personnummer för deltagare %d.', $i + 1));
                if ($pnr && isset($seen[$pnr])) return self::error('Samma personnummer har angetts för flera deltagare.');
                if ($pnr) $seen[$pnr] = true;
                $people[] = ['name' => $pname, 'pnr' => (string) $pnr];
            }
            if (!$opts['admin'] && count($people) !== $participants) return self::error(sprintf('Ange namn och personnummer för alla %d deltagare.', $participants));
            if (count($people) > $participants) return self::error('Fler deltagare har angetts än antalet platser.');
        }

        $price = (float) get_post_meta($course_id, '_eka_price', true);
        $total = round($price * $participants, 2);
        $deposit = round($total * EKA_Core::deposit_percent($course_id) / 100, 2);
        $status = isset(EKA_Core::STATUSES[$opts['status']]) && $opts['status'] !== 'cancelled' ? $opts['status'] : 'pending';
        $reg = ['course_id' => $course_id, 'session_key' => $session, 'name' => $name, 'email' => $email, 'phone' => $phone, 'address' => $address, 'postcode' => $postcode, 'city' => $city, 'participants' => $participants, 'total_amount' => $total, 'deposit_amount' => $deposit, 'payment_reference' => 'KURS-' . strtoupper(wp_generate_password(8, false, false)), 'payment_status' => $status, 'created_at' => current_time('mysql')];

        // Platskontroll och sparande under lås, så att två samtidiga anmälningar inte kan ta samma plats.
        global $wpdb;
        if (!EKA_Core::lock_session($course_id, $session)) return self::error('Det kommer in många anmälningar just nu. Försök igen om en stund.');
        $available = max(0, (int) $selected['max'] - EKA_Core::booked_count($course_id, $session));
        if ($participants > $available && !$opts['overbook']) {
            EKA_Core::unlock_session($course_id, $session);
            return self::error($available ? sprintf('Det finns bara %d platser kvar på detta kurstillfälle.', $available) : 'Kurstillfället är tyvärr fullbokat.');
        }
        $ok = $wpdb->insert(EKA_DB::table('registrations'), $reg, ['%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%f', '%f', '%s', '%s', '%s']);
        $registration_id = (int) $wpdb->insert_id;
        if ($ok) {
            foreach ($people as $p) {
                if (!$wpdb->insert(EKA_DB::table('participants'), ['registration_id' => $registration_id, 'name' => $p['name'], 'personal_number' => $p['pnr'] !== '' ? EKA_Core::encrypt($p['pnr']) : ''], ['%d', '%s', '%s'])) {
                    EKA_Core::delete_registration($registration_id);
                    $ok = false;
                    break;
                }
            }
        }
        EKA_Core::unlock_session($course_id, $session);
        if (!$ok) return self::error('Anmälan kunde inte sparas. Försök igen.');

        $wants_newsletter = !empty($input['newsletter']);
        EKA_Core::subscribe($course_id, $email, $name, $wants_newsletter);
        do_action('eka_after_registration', $course_id, $reg, $wants_newsletter);
        if ($opts['welcome']) EKA_Mailer::send_welcome($course_id, $reg, $people);
        if ($opts['notify']) EKA_Mailer::notify_responsible($course_id, $reg, $people);

        return ['reg' => $reg, 'people' => $people, 'id' => $registration_id];
    }

    /** Läser formulärfälten (samma namn i båda formulären). */
    public static function input_from_post() {
        $people = [];
        foreach ((array) ($_POST['eka_participants'] ?? []) as $row) {
            $people[] = ['name' => wp_unslash($row['name'] ?? ''), 'pnr' => wp_unslash($row['pnr'] ?? '')];
        }
        return [
            'session' => sanitize_text_field(wp_unslash($_POST['session'] ?? '')),
            'name' => wp_unslash($_POST['name'] ?? ''),
            'email' => wp_unslash($_POST['email'] ?? ''),
            'phone' => wp_unslash($_POST['phone'] ?? ''),
            'address' => wp_unslash($_POST['address'] ?? ''),
            'postcode' => wp_unslash($_POST['postcode'] ?? ''),
            'city' => wp_unslash($_POST['city'] ?? ''),
            'participants' => $_POST['participants'] ?? 1,
            'people' => $people,
            'newsletter' => !empty($_POST['newsletter']),
        ];
    }

    private static function error($message) {
        return new WP_Error('eka_registration', $message);
    }
}
