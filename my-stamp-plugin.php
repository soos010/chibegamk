<?php
/*
Plugin Name: My Stamp Plugin
Description: Personnalisation de tampons, cartes digitales avec AR, analytics, leads, chat, et intégration WooCommerce.
Version: 2.6.2
Author: You
Text Domain: my-stamp-plugin
*/

if (!defined('ABSPATH')) { exit; }

/* Helpers */
function msp_assets_url($rel = '') {
	$url = plugins_url('assets/' . ltrim($rel, '/'), __FILE__);
	return $url;
}
function msp_assets_path($rel = '') {
	return plugin_dir_path(__FILE__) . 'assets/' . ltrim($rel, '/');
}

function msp_save_data_url_image($dataUrl, $filename = 'image.png'){
	// فقط data:image/png|jpg|jpeg
	if (!preg_match('/^data:image\/(png|jpe?g);base64,(.+)$/i', (string)$dataUrl, $m)) return '';
	$type = strtolower($m[1]);
	$bin  = base64_decode($m[2]);
	if ($bin === false) return '';

	$upload = wp_upload_dir();
	$ext = ($type === 'jpeg' || $type === 'jpg') ? 'jpg' : 'png';
	$base = sanitize_file_name(pathinfo($filename, PATHINFO_FILENAME)) . '.' . $ext;
	$path = trailingslashit($upload['path']) . wp_unique_filename($upload['path'], $base);

	if (!file_put_contents($path, $bin)) return '';

	$attach_id = wp_insert_attachment([
		'post_mime_type' => 'image/' . $ext,
		'post_title'     => sanitize_file_name($base),
		'post_content'   => '',
		'post_status'    => 'inherit'
	], $path);

	if (is_wp_error($attach_id) || !$attach_id) return '';

	require_once ABSPATH . 'wp-admin/includes/image.php';
	$meta = wp_generate_attachment_metadata($attach_id, $path);
	wp_update_attachment_metadata($attach_id, $meta);

	$url = wp_get_attachment_url($attach_id);
	return $url ?: '';
}

function msp_get_page_url_by_slug($slug) {
	$page = get_page_by_path($slug);
	if ($page) return get_permalink($page->ID);
	return home_url('/' . trim($slug, '/') . '/');
}

/* Themes */
function msp_valid_themes() {
    return [
        'luxe' => 'Luxe Navy/Or',
        'white' => 'Classic White',
        'black' => 'Elegant Black',
        'brown' => 'Brown Pro'
    ];
}

/* Create pages and database tables on activation */
register_activation_hook(__FILE__, function () {
	$pages = [
		'stamp-customizer' => ['title' => 'Stamp Customizer', 'content' => '[stamp_customizer_iframe]'],
		'digital-card' => ['title' => 'Digital Card', 'content' => '[digital_card_iframe][dc_user_form]'],
		'login' => ['title' => 'Connexion', 'content' => '[msp_login_form]'],
		'ar-builder' => ['title' => 'Constructeur AR', 'content' => '[msp_ar_builder]'],
		'dashboard' => ['title' => 'Tableau de bord', 'content' => '[msp_user_dashboard]'],
		'ar-form' => ['title' => 'Formulaire AR', 'content' => '[msp_ar_form]'],
		'card-preview' => ['title' => 'Aperçu de la carte', 'content' => '[msp_card_preview]'],
		'card-view' => ['title' => 'Ma carte', 'content' => '[msp_view_card]'],
		'chat' => ['title' => 'Chat', 'content' => '[msp_chat]'],
		'register' => ['title' => 'Créer un compte', 'content' => '[msp_register_form]'],
		'stamp-customize' => ['title' => 'Choix personnalisation', 'content' => '[msp_stamp_customize_choice]'],
	];
	foreach ($pages as $slug => $page_data) {
		$existing_page = get_page_by_path($slug);
		if (!$existing_page) {
			wp_insert_post([
				'post_title' => $page_data['title'],
				'post_name' => $slug,
				'post_status' => 'publish',
				'post_type' => 'page',
				'post_content' => $page_data['content']
			]);
		}
	}

	global $wpdb;
	require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
	$charset = $wpdb->get_charset_collate();

	$analytics_table = $wpdb->prefix . 'digital_card_analytics';
	dbDelta("CREATE TABLE $analytics_table (
		id mediumint(9) NOT NULL AUTO_INCREMENT,
		card_id mediumint(9) NOT NULL,
		user_id mediumint(9) NOT NULL,
		action_type varchar(50) NOT NULL,
		action_data text,
		ip_address varchar(45),
		user_agent text,
		created_at datetime DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		KEY card_id (card_id),
		KEY user_id (user_id),
		KEY action_type (action_type)
	) $charset;");

	$leads_table = $wpdb->prefix . 'digital_card_leads';
	dbDelta("CREATE TABLE $leads_table (
		id mediumint(9) NOT NULL AUTO_INCREMENT,
		card_id mediumint(9) NOT NULL,
		user_id mediumint(9) NOT NULL,
		lead_name varchar(255) NOT NULL,
		lead_email varchar(255),
		lead_phone varchar(50),
		lead_company varchar(255),
		lead_message text,
		ip_address varchar(45),
		created_at datetime DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		KEY card_id (card_id),
		KEY user_id (user_id)
	) $charset;");

	$company_table = $wpdb->prefix . 'digital_card_companies';
	dbDelta("CREATE TABLE $company_table (
		id mediumint(9) NOT NULL AUTO_INCREMENT,
		user_id mediumint(9) NOT NULL,
		company_name varchar(255) NOT NULL,
		company_logo varchar(500),
		company_address text,
		company_phone varchar(50),
		company_email varchar(255),
		company_website varchar(255),
		company_social text,
		created_at datetime DEFAULT CURRENT_TIMESTAMP,
		updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		KEY user_id (user_id)
	) $charset;");

	$threads = $wpdb->prefix.'msp_chat_threads';
	$messages= $wpdb->prefix.'msp_chat_messages';
	dbDelta("CREATE TABLE $threads (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		user_id BIGINT UNSIGNED NOT NULL,
		created_at datetime DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id), KEY user_id (user_id)
	) $charset;");
	dbDelta("CREATE TABLE $messages (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		thread_id BIGINT UNSIGNED NOT NULL,
		sender varchar(10) NOT NULL,
		message longtext NOT NULL,
		created_at datetime DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id), KEY thread_id (thread_id)
	) $charset;");

	flush_rewrite_rules();
});

add_action('init', function(){
	register_post_type('msp_stamp_request', [
		'labels' => ['name'=>'Demandes Tampon','singular_name'=>'Demande Tampon'],
		'public' => false,
		'show_ui' => true,
		'menu_icon' => 'dashicons-forms',
		'supports' => ['title','editor','custom-fields'],
	]);
});

/* Ensure required pages exist (if plugin updated after install) */
add_action('admin_init', function () {
	$pages = [
		'ar-form' => ['title' => 'Formulaire AR', 'content' => '[msp_ar_form]'],
		'card-preview' => ['title' => 'Aperçu de la carte', 'content' => '[msp_card_preview]'],
		'card-view' => ['title' => 'Ma carte', 'content' => '[msp_view_card]'],
	];
	foreach ($pages as $slug => $data) {
		if (!get_page_by_path($slug)) {
			wp_insert_post([
				'post_title' => $data['title'],
				'post_name' => $slug,
				'post_status' => 'publish',
				'post_type' => 'page',
				'post_content' => $data['content']
			]);
		}
	}
});

/* Settings: reCAPTCHA + email verification + Global pricing */
add_action('admin_menu', function(){
	add_menu_page('MSP Dashboard','MSP Dashboard','manage_options','msp-dashboard','msp_admin_dashboard_page','dashicons-chart-area',30);
	add_submenu_page('msp-dashboard','Sécurité (reCAPTCHA + Email)','Sécurité','manage_options','msp-security','msp_admin_security_page');
	add_submenu_page('msp-dashboard','Tarification Globale','Tarification','manage_options','msp-pricing','msp_admin_pricing_page');
});
function msp_admin_security_page(){
	if (!current_user_can('manage_options')) return;
	if (isset($_POST['msp_save_security']) && check_admin_referer('msp_sec_opts')){
		update_option('msp_recaptcha_site', sanitize_text_field($_POST['msp_recaptcha_site'] ?? ''));
		update_option('msp_recaptcha_secret', sanitize_text_field($_POST['msp_recaptcha_secret'] ?? ''));
		update_option('msp_email_verify_required', isset($_POST['msp_email_verify_required']) ? '1' : '0');
		echo '<div class="updated"><p>Enregistré.</p></div>';
	}
	$site = esc_attr(get_option('msp_recaptcha_site',''));
	$secret = esc_attr(get_option('msp_recaptcha_secret',''));
	$req = get_option('msp_email_verify_required','1')==='1';
	echo '<div class="wrap"><h1>Sécurité</h1><form method="post">';
	wp_nonce_field('msp_sec_opts');
	echo '<table class="form-table">
<tr><th>reCAPTCHA site key</th><td><input type="text" name="msp_recaptcha_site" value="'.$site.'" class="regular-text"></td></tr>
<tr><th>reCAPTCHA secret</th><td><input type="text" name="msp_recaptcha_secret" value="'.$secret.'" class="regular-text"></td></tr>
<tr><th>Exiger vérification email</th><td><label><input type="checkbox" name="msp_email_verify_required" '.($req?'checked':'').'> Oui</label></td></tr>
</table>
<p><button class="button button-primary" name="msp_save_security" value="1">Enregistrer</button></p>
</form></div>';
}
function msp_admin_pricing_page(){
	if (!current_user_can('manage_options')) return;
	if (isset($_POST['msp_save_pricing']) && check_admin_referer('msp_price_opts')){
		update_option('msp_dc_price_bois', sanitize_text_field($_POST['msp_dc_price_bois'] ?? '0'));
		update_option('msp_dc_price_metal', sanitize_text_field($_POST['msp_dc_price_metal'] ?? '0'));
		update_option('msp_dc_price_pvc', sanitize_text_field($_POST['msp_dc_price_pvc'] ?? '0'));
		update_option('msp_price_ar_target', sanitize_text_field($_POST['msp_price_ar_target'] ?? '0'));
		update_option('msp_service_product_id', intval($_POST['msp_service_product_id'] ?? 0));

		$ink_lines   = array_map('trim', explode("\n", str_replace("\r",'', (string)($_POST['msp_stamp_price_ink_map'] ?? ''))));
		$shape_lines = array_map('trim', explode("\n", str_replace("\r",'', (string)($_POST['msp_stamp_price_shape_map'] ?? ''))));
		$size_lines  = array_map('trim', explode("\n", str_replace("\r",'', (string)($_POST['msp_stamp_price_size_map'] ?? ''))));

		update_option('msp_stamp_price_ink_map', wp_json_encode($ink_lines));
		update_option('msp_stamp_price_shape_map', wp_json_encode($shape_lines));
		update_option('msp_stamp_price_size_map', wp_json_encode($size_lines));

		echo '<div class="updated"><p>Tarifs enregistrés.</p></div>';
	}
	$bois = esc_attr(get_option('msp_dc_price_bois','0'));
	$metal = esc_attr(get_option('msp_dc_price_metal','0'));
	$pvc = esc_attr(get_option('msp_dc_price_pvc','0'));
	$ink_map = json_decode(get_option('msp_stamp_price_ink_map','[]'), true);
	$shape_map = json_decode(get_option('msp_stamp_price_shape_map','[]'), true);
	$size_map = json_decode(get_option('msp_stamp_price_size_map','[]'), true);
	$ar_target = esc_attr(get_option('msp_price_ar_target','0'));
	$service_pid = intval(get_option('msp_service_product_id', 0));
	echo '<div class="wrap"><h1>Tarification Globale</h1><form method="post">';
	wp_nonce_field('msp_price_opts');
	echo '<h2>Carte Digitale (matériaux)</h2>
<table class="form-table">
<tr><th>Bois (€)</th><td><input name="msp_dc_price_bois" value="'.$bois.'" class="regular-text"></td></tr>
<tr><th>Métal (€)</th><td><input name="msp_dc_price_metal" value="'.$metal.'" class="regular-text"></td></tr>
<tr><th>PVC (€)</th><td><input name="msp_dc_price_pvc" value="'.$pvc.'" class="regular-text"></td></tr>
</table>
<h2>Tampon (prix par option)</h2>
<p>Format: une ligne par clé=prix. Ex: noir=1.2 | circle=2.0 | small=0.5</p>
<table class="form-table">
<tr><th>Couleurs (encre)</th><td><textarea name="msp_stamp_price_ink_map" rows="6" class="large-text">'.esc_textarea(is_array($ink_map)?implode("\n",$ink_map):'').'</textarea></td></tr>
<tr><th>Formes</th><td><textarea name="msp_stamp_price_shape_map" rows="6" class="large-text">'.esc_textarea(is_array($shape_map)?implode("\n",$shape_map):'').'</textarea></td></tr>
<tr><th>Tailles</th><td><textarea name="msp_stamp_price_size_map" rows="6" class="large-text">'.esc_textarea(is_array($size_map)?implode("\n",$size_map):'').'</textarea></td></tr>
</table>
<h2>AR Target</h2>
<table class="form-table">
<tr><th>Prix par cible AR (€)</th>
<td><input name="msp_price_ar_target" value="'.$ar_target.'" class="regular-text"></td></tr>
</table>';
echo '<h2>Produit Service (fallback)</h2>
<table class="form-table">
<tr><th>ID produit service (virtuel, prix 0)</th>
<td><input name="msp_service_product_id" value="'.esc_attr($service_pid).'" class="regular-text"></td></tr>
</table>
<p><button class="button button-primary" name="msp_save_pricing" value="1">Enregistrer</button></p>
</form></div>';
}
function msp_parse_kv_lines_to_map($lines){
	$map = [];
	if (is_array($lines)) {
		foreach ($lines as $ln) {
			$ln = trim($ln);
			if (!$ln) continue;
			if (strpos($ln,'=') !== false) {
				list($k,$v) = array_map('trim', explode('=', $ln, 2));
				$map[strtolower($k)] = floatval(str_replace(',','.',$v));
			}
		}
	}
	return $map;
}

/* Auth helpers */
function msp_is_user_logged_in() { return is_user_logged_in(); }
function msp_redirect_to_login() {
	if (!msp_is_user_logged_in()) {
		$login_url = msp_get_page_url_by_slug('login');
		if ($login_url) {
			wp_redirect($login_url . '?redirect=' . urlencode($_SERVER['REQUEST_URI']));
			exit;
		}
	}
}

/* Email verification endpoint */
add_action('template_redirect', function(){
	if (isset($_GET['msp_verify']) && $_GET['msp_verify']=='1') {
		$user_id = intval($_GET['user'] ?? 0);
		$token = sanitize_text_field($_GET['token'] ?? '');
		$good = ($user_id && $token && get_user_meta($user_id,'msp_verif_token',true)===$token);
		if ($good) {
			update_user_meta($user_id,'msp_email_verified','1');
			delete_user_meta($user_id,'msp_verif_token');
			wp_safe_redirect(msp_get_page_url_by_slug('login').'?verified=1'); exit;
		}
		wp_safe_redirect(msp_get_page_url_by_slug('login').'?verified=0'); exit;
	}
});

add_action('init', function(){
	if (!empty($_POST['msp_login_nonce']) && wp_verify_nonce($_POST['msp_login_nonce'],'msp_login_nonce')) {
		$username = sanitize_text_field($_POST['msp_username'] ?? '');
		$password = $_POST['msp_password'] ?? '';
		$recaptcha = sanitize_text_field($_POST['g-recaptcha-response'] ?? '');
		$redirect_url = isset($_POST['redirect']) ? esc_url_raw($_POST['redirect']) : home_url('/dashboard/');
		if (!$username || !$password) { wp_safe_redirect( add_query_arg('error', urlencode('Tous les champs sont requis'), msp_get_page_url_by_slug('login')) ); exit; }
		if (!msp_verify_recaptcha($recaptcha)) { wp_safe_redirect( add_query_arg('error', urlencode('reCAPTCHA invalide'), msp_get_page_url_by_slug('login')) ); exit; }

		$user = wp_signon(['user_login'=>$username,'user_password'=>$password,'remember'=>true], is_ssl());
		if (is_wp_error($user)) { wp_safe_redirect( add_query_arg('error', urlencode('Identifiants incorrects'), msp_get_page_url_by_slug('login')) ); exit; }

		if (get_option('msp_email_verify_required','1')==='1' && get_user_meta($user->ID,'msp_email_verified',true)!=='1') {
			wp_logout();
			wp_safe_redirect( add_query_arg('error', urlencode('Veuillez vérifier votre email avant de vous connecter.'), msp_get_page_url_by_slug('login')) ); exit;
		}
		wp_set_auth_cookie($user->ID, true, is_ssl());
		wp_set_current_user($user->ID);
		do_action('wp_login', $user->user_login, $user);
		wp_safe_redirect($redirect_url); exit;
	}
});

/* reCAPTCHA verify */
function msp_verify_recaptcha($token){
	$secret = '6LeWN8crAAAAAAEiJd0bTm7ejQHoaOrIrWm4sKAA'; // Hardcoded secret key
	if (!$secret) return true; // skip if not configured
	$resp = wp_remote_post("https://www.google.com/recaptcha/api/siteverify", [
		'timeout'=>10,
		'body'=>[
			'secret'=>$secret,
			'response'=>$token,
			'remoteip'=>$_SERVER['REMOTE_ADDR'] ?? ''
		]
	]);
	if (is_wp_error($resp)) return false;
	$body = json_decode(wp_remote_retrieve_body($resp), true);
	return !empty($body['success']);
}

/* Login form (AJAX, wp_signon) */
add_shortcode('msp_login_form', function () {
	if (is_user_logged_in()) {
		$redirect_url = isset($_GET['redirect']) ? $_GET['redirect'] : home_url('/dashboard/');
		wp_redirect($redirect_url);
		exit;
	}
	$site_key = '6LeWN8crAAAAACZRNfnToJygZMfOHBStiLPry0vI'; // Hardcoded site key
	$msg = '';
	if (isset($_GET['verified'])) {
		$msg = $_GET['verified']=='1' ? 'Votre email a été vérifié. Vous pouvez vous connecter.' : 'Lien de vérification invalide.';
	}
	if (isset($_GET['checkemail'])) {
		$msg = 'Un email de vérification a été envoyé. Veuillez vérifier votre boîte de réception.';
	}
	$current_redirect = isset($_GET['redirect']) ? esc_attr($_GET['redirect']) : home_url('/dashboard/');
	ob_start(); ?>
	<div style="max-width:400px;margin:50px auto;background:#fff;border-radius:12px;box-shadow:0 10px 25px rgba(0,0,0,0.1);padding:32px;">
		<h2 style="margin:0 0 24px;color:#1f2937;text-align:center;">Connexion</h2>
		<?php if ($msg): ?>
		<div style="background:#ecfeff;border:1px solid #a5f3fc;color:#155e75;padding:12px;border-radius:8px;margin-bottom:16px;"><?php echo esc_html($msg); ?></div>
		<?php endif; ?>
		<?php if (isset($_GET['error'])): ?>
		<div style="background:#fef2f2;border:1px solid #fecaca;color:#dc2626;padding:12px;border-radius:8px;margin-bottom:20px;">
			<?php echo esc_html($_GET['error']); ?>
		</div>
		<?php endif; ?>
		<form id="mspLoginForm" method="post" style="display:grid;gap:16px;">
			<?php wp_nonce_field('msp_login_nonce', 'msp_login_nonce'); ?>
			<input type="hidden" name="redirect" value="<?php echo esc_attr($current_redirect); ?>">
			<div>
				<label style="display:block;margin-bottom:6px;font-weight:600;color:#374151;">Nom d'utilisateur ou Email *</label>
				<input type="text" name="msp_username" required style="width:100%;padding:12px;border:1px solid #d1d5db;border-radius:8px;font-size:16px;">
			</div>
			<div>
				<label style="display:block;margin-bottom:6px;font-weight:600;color:#374151;">Mot de passe *</label>
				<input type="password" name="msp_password" required style="width:100%;padding:12px;border:1px solid #d1d5db;border-radius:8px;font-size:16px;">
			</div>
			<?php if ($site_key): ?>
			<div class="g-recaptcha" data-sitekey="<?php echo $site_key; ?>"></div>
			<script src="https://www.google.com/recaptcha/api.js" async defer></script>
			<?php endif; ?>
			<div style="text-align:center;margin-top:20px;">
				<button type="submit" style="background:#2563eb;color:#fff;border:none;padding:12px 32px;border-radius:8px;font-weight:600;cursor:pointer;font-size:16px;width:100%;">Se connecter</button>
			</div>
		</form>
		<div style="text-align:center;margin-top:20px;padding-top:20px;border-top:1px solid #e5e7eb;">
			<p style="margin:0;color:#6b7280;">Pas encore de compte ?</p>
			<a href="<?php echo esc_url(msp_get_page_url_by_slug('register')); ?>" style="color:#2563eb;text-decoration:none;font-weight:600;">Créer un compte</a>
		</div>
	</div>
	<script>
	// AJAX progressive enhancement (fallback غیر-AJAX فعال است)
	document.getElementById('mspLoginForm').addEventListener('submit', function(e) {
		<?php /* اگر AJAX کار نکرد، فرم به صورت معمول POST می‌شود و هندلر init لاگین می‌کند */ ?>
		e.preventDefault();
		const form = this;
		const fd = new FormData(form);
		fd.append('action', 'msp_login_user');
		fetch('<?php echo admin_url('admin-ajax.php'); ?>', { method: 'POST', body: fd, credentials:'same-origin' })
		.then(r => r.json()).then(d => {
			if (d.success) { window.location.href = d.data.redirect_url; }
			else { window.location.href = '<?php echo get_permalink(); ?>?error=' + encodeURIComponent(d.data); }
		}).catch(() => { form.submit(); });
	});
	</script>
	<?php return ob_get_clean();
});
add_action('wp_ajax_msp_login_user', 'msp_login_user_handler');
add_action('wp_ajax_nopriv_msp_login_user', 'msp_login_user_handler');
function msp_login_user_handler() {
	if (!wp_verify_nonce($_POST['msp_login_nonce'] ?? '', 'msp_login_nonce')) wp_send_json_error('Erreur de sécurité');
	$username = sanitize_text_field($_POST['msp_username'] ?? ''); $password = $_POST['msp_password'] ?? '';
	$recaptcha = sanitize_text_field($_POST['g-recaptcha-response'] ?? '');
	$redirect_url = isset($_POST['redirect']) ? esc_url_raw($_POST['redirect']) : home_url('/dashboard/');
	if (!$username || !$password) wp_send_json_error('Tous les champs sont requis');
	if (!msp_verify_recaptcha($recaptcha)) wp_send_json_error('reCAPTCHA invalide');

	$user = wp_signon(['user_login'=>$username,'user_password'=>$password,'remember'=>true], is_ssl());
	if (is_wp_error($user)) wp_send_json_error('Identifiants incorrects');

	if (get_option('msp_email_verify_required','1')==='1' && get_user_meta($user->ID,'msp_email_verified',true)!=='1') {
		wp_logout();
		wp_send_json_error('Veuillez vérifier votre email avant de vous connecter.');
	}
	// تضمین ست شدن کوکی روی برخی میزبان‌ها/پراکسی‌ها
	wp_set_auth_cookie($user->ID, true, is_ssl());
	wp_set_current_user($user->ID);
	do_action('wp_login', $user->user_login, $user);

	wp_send_json_success([ 'redirect_url' => $redirect_url, 'message' => 'Connexion réussie' ]);
}

/* Registration (AJAX) with HTML email */
add_shortcode('msp_register_form', function () {
	if (is_user_logged_in()) { wp_redirect(home_url('/dashboard/')); exit; }
	$site_key = '6LeWN8crAAAAACZRNfnToJygZMfOHBStiLPry0vI'; // Hardcoded site key
	ob_start(); ?>
	<div style="max-width:420px;margin:40px auto;background:#fff;border-radius:12px;box-shadow:0 10px 25px rgba(0,0,0,.1);padding:24px;">
		<h2 style="margin:0 0 16px;text-align:center;color:#111827">Créer un compte</h2>
		<form id="mspRegisterForm" method="post" style="display:grid;gap:12px;">
			<?php wp_nonce_field('msp_register_nonce','msp_register_nonce'); ?>
			<label style="font-weight:600;color:#374151">Nom d'utilisateur *</label>
			<input type="text" name="username" required style="padding:10px;border:1px solid #d1d5db;border-radius:8px">
			<label style="font-weight:600;color:#374151">Email *</label>
			<input type="email" name="email" required style="padding:10px;border:1px solid #d1d5db;border-radius:8px">
			<label style="font-weight:600;color:#374151">Mot de passe *</label>
			<input type="password" name="password" required style="padding:10px;border:1px solid #d1d5db;border-radius:8px">
			<?php if ($site_key): ?>
			<div class="g-recaptcha" data-sitekey="<?php echo $site_key; ?>"></div>
			<script src="https://www.google.com/recaptcha/api.js" async defer></script>
			<?php endif; ?>
			<button type="submit" style="margin-top:6px;background:#2563eb;color:#fff;border:none;border-radius:8px;padding:12px;font-weight:700;cursor:pointer">Créer le compte</button>
			<div id="mspRegMsg" style="display:none;margin-top:8px;color:#b91c1c;font-weight:600"></div>
		</form>
		<p style="margin-top:12px;text-align:center;color:#6b7280">Déjà inscrit ? <a href="<?php echo esc_url(msp_get_page_url_by_slug('login')); ?>">Connexion</a></p>
	</div>
	<script>
	document.getElementById('mspRegisterForm').addEventListener('submit', function(e){
		e.preventDefault();
		const fd = new FormData(this);
		fd.append('action','msp_register_user');
		<?php if ($site_key): ?>fd.append('g-recaptcha-response', grecaptcha.getResponse());<?php endif; ?>
		fetch('<?php echo admin_url('admin-ajax.php'); ?>',{method:'POST',body:fd,credentials:'same-origin'})
		.then(r=>r.json()).then(j=>{
			if(j && j.success){ window.location.href = j.data.redirect; }
			else{
				const m=document.getElementById('mspRegMsg');
				m.textContent = (j && j.data) ? j.data : 'Erreur';
				m.style.display='block';
			}
		}).catch(()=>{ const m=document.getElementById('mspRegMsg'); m.textContent='Erreur réseau'; m.style.display='block'; });
	});
	</script>
	<?php return ob_get_clean();
});
add_action('wp_ajax_nopriv_msp_register_user','msp_register_user_handler');
function msp_register_user_handler(){
	if (!isset($_POST['msp_register_nonce']) || !wp_verify_nonce($_POST['msp_register_nonce'],'msp_register_nonce')) {
		wp_send_json_error('Erreur de sécurité',400);
	}
	$recaptcha = sanitize_text_field($_POST['g-recaptcha-response'] ?? '');
	if (!msp_verify_recaptcha($recaptcha)) wp_send_json_error('reCAPTCHA invalide',400);

	$username = sanitize_user($_POST['username'] ?? '');
	$email    = sanitize_email($_POST['email'] ?? '');
	$password = $_POST['password'] ?? '';
	if (!$username || !$email || !$password){ wp_send_json_error('Champs requis manquants',400); }
	if (username_exists($username)){ wp_send_json_error('Nom d’utilisateur déjà pris',400); }
	if (email_exists($email)){ wp_send_json_error('Email déjà utilisé',400); }

	$user_id = wp_create_user($username, $password, $email);
	if (is_wp_error($user_id)){ wp_send_json_error('Échec de création de compte',500); }

	if (get_option('msp_email_verify_required','1')==='1') {
		$token = wp_generate_password(32, false, false);
		update_user_meta($user_id,'msp_email_verified','0');
		update_user_meta($user_id,'msp_verif_token',$token);
		$link = add_query_arg(['msp_verify'=>'1','user'=>$user_id,'token'=>$token], home_url('/'));
		add_filter('wp_mail_content_type', function(){ return 'text/html; charset=UTF-8'; });
		wp_mail($email, 'Vérifiez votre email', 'Cliquez pour vérifier votre compte: <a href="'.esc_url($link).'">'.esc_html($link).'</a>');
		remove_filter('wp_mail_content_type', '__return_false');
		wp_send_json_success(['redirect'=> msp_get_page_url_by_slug('login').'?checkemail=1' ]);
	}

	$creds = ['user_login'=>$username,'user_password'=>$password,'remember'=>true];
	$user = wp_signon($creds, is_ssl());
	if (is_wp_error($user)) {
		wp_send_json_success(['redirect'=> msp_get_page_url_by_slug('login') ]);
	} else {
		wp_send_json_success(['redirect'=> msp_get_page_url_by_slug('dashboard') ]);
	}
}
add_filter('register_url', function($url){
	$page = get_page_by_path('register');
	return $page ? get_permalink($page->ID) : $url;
});

/* CPTs */
add_action('init', function() {
	register_post_type('ecard_digital_card', [
		'labels' => [
			'name' => 'Cartes Digitales',
			'singular_name' => 'Carte Digitale',
			'add_new' => 'Ajouter une carte',
			'add_new_item' => 'Ajouter une nouvelle carte',
			'edit_item' => 'Modifier la carte',
			'new_item' => 'Nouvelle carte',
			'view_item' => 'Voir la carte',
			'search_items' => 'Rechercher des cartes',
			'not_found' => 'Aucune carte trouvée',
			'not_found_in_trash' => 'Aucune carte trouvée dans la corbeille'
		],
		'public' => true,
		'has_archive' => true,
		'supports' => ['title', 'editor', 'thumbnail'],
		'menu_icon' => 'dashicons-id-alt',
		'rewrite' => ['slug' => 'ecard'],
		'has_archive' => 'ecards'
	]);
	register_post_type('msp_ar_experience', [
		'labels' => [
			'name' => 'Expériences AR',
			'singular_name' => 'Expérience AR',
			'add_new' => 'Ajouter une expérience',
			'add_new_item' => 'Ajouter une nouvelle expérience',
			'edit_item' => 'Modifier l\'expérience',
			'new_item' => 'Nouvelle expérience',
			'view_item' => 'Voir l\'expérience',
			'search_items' => 'Rechercher des expériences',
			'not_found' => 'Aucune expérience trouvée',
			'not_found_in_trash' => 'Aucune expérience trouvée dans la corbeille'
		],
		'public' => true,
		'has_archive' => true,
		'supports' => ['title', 'editor', 'thumbnail'],
		'menu_icon' => 'dashicons-video-alt3',
		'rewrite' => ['slug' => 'ar-experience']
	]);
});
/* Digital Card customizer container */
add_shortcode('digital_card_iframe', function() {
	$iframe_url = msp_assets_url('dc-customizer.html');
	ob_start(); ?>
	<div style="position:relative">
		<iframe id="mspDcIframe" src="<?php echo esc_url($iframe_url); ?>" style="width:100%;height:680px;border:none;border-radius:8px;"></iframe>
		<div style="display:flex;gap:10px;margin-top:10px">
			<button id="mspSaveDcDesign" class="button" style="background:#111827;color:#fff;border:none;border-radius:8px;padding:10px 12px;cursor:pointer;">Sauvegarder le design</button>
			<span id="mspSaveDcMsg" style="display:none;color:#16a34a;font-weight:600">Sauvegardé.</span>
		</div>
	</div>
	<script>
	document.getElementById('mspSaveDcDesign').addEventListener('click', function(){
		let design=null;
		try{ design = localStorage.getItem('dc_design'); }catch(e){}
		if(!design){ alert("Aucun design trouvé."); return; }
		const fd=new FormData();
		fd.append('action','msp_save_user_design');
		fd.append('type','card');
		fd.append('payload', design);
		fd.append('security','<?php echo wp_create_nonce('msp_save_design'); ?>');
		fetch('<?php echo admin_url('admin-ajax.php'); ?>',{method:'POST',body:fd,credentials:'same-origin'})
		.then(r=>r.json()).then(j=>{ if(j.success){ const m=document.getElementById('mspSaveDcMsg'); m.style.display='inline'; setTimeout(()=>m.style.display='none',2000);} else { alert('Erreur de sauvegarde'); }})
		.catch(()=>alert('Erreur réseau'));
	});
	</script>
	<?php return ob_get_clean();
});

/* Save user designs */
add_action('wp_ajax_msp_save_user_design', function(){
	if(!is_user_logged_in()) wp_send_json_error(['msg'=>'noauth'],403);
	if(!wp_verify_nonce($_POST['security'] ?? '', 'msp_save_design')) wp_send_json_error(['msg'=>'badnonce'],400);
	$type = sanitize_text_field($_POST['type'] ?? '');
	$payload = wp_unslash($_POST['payload'] ?? '');
	$user_id = get_current_user_id();
	if(!$type || !$payload) wp_send_json_error(['msg'=>'invalid'],400);
	if($type==='card'){
		$list = get_user_meta($user_id, 'msp_saved_cards', true);
		$list = is_array($list)?$list:[];
		$list[] = ['ts'=>current_time('mysql'), 'design'=>$payload];
		if(count($list)>20) $list = array_slice($list, -20);
		update_user_meta($user_id, 'msp_saved_cards', $list);
	}else if($type==='stamp'){
		$list = get_user_meta($user_id, 'msp_saved_stamps', true);
		$list = is_array($list)?$list:[];
		$list[] = ['ts'=>current_time('mysql'), 'customization'=>$payload];
		if(count($list)>20) $list = array_slice($list, -20);
		update_user_meta($user_id, 'msp_saved_stamps', $list);
	}else{
		wp_send_json_error(['msg'=>'type'],400);
	}
	wp_send_json_success(['ok'=>true]);
});

add_shortcode('dc_user_form', function() {
	$assets_url = plugins_url('assets/', __FILE__);
	$icons = [
		'phone'     => $assets_url . 'phone.svg',
		'website'   => $assets_url . 'website.svg',
		'email'     => $assets_url . 'email.svg',
		'instagram' => $assets_url . 'instagram.svg',
		'telegram'  => $assets_url . 'telegram.svg',
		'whatsapp'  => $assets_url . 'whatsapp.svg',
		'linkedin'  => $assets_url . 'linkedin.svg',
		'github'    => $assets_url . 'github.svg',
		'facebook'  => $assets_url . 'facebook.svg',
	];
	ob_start(); ?>
	<style>
	.dc-user-main {max-width:980px;margin:32px auto;background:#fff;border-radius:12px;box-shadow:0 10px 25px rgba(0,0,0,0.1);padding:24px;}
	.dc-user-title {margin-bottom:20px;color:#1f2937;text-align:center;font-size:2rem;font-weight:900;}
	.dc-user-grid {display:grid;grid-template-columns:1fr 600px;gap:24px;}
	@media (max-width:900px){.dc-user-grid{grid-template-columns:1fr;gap:18px;}}
	.dc-user-form {display:grid;gap:16px;}
	.dc-user-form label {display:block;margin-bottom:6px;font-weight:600;color:#374151;}
	.dc-user-form input,.dc-user-form textarea,.dc-user-form select {width:100%;padding:12px;border:1px solid #d1d5db;border-radius:8px;}
	.dc-user-form textarea {resize:vertical;}
	.dc-user-form .dc-row {display:grid;grid-template-columns:1fr 1fr;gap:16px;}
	.dc-user-form .dc-row3 {display:grid;grid-template-columns:repeat(3,1fr);gap:12px;}
	.dc-user-form .dc-actions {display:flex;gap:10px;flex-wrap:wrap;margin-top:8px;}
	.dc-preview-box {background:#f8fafc;border:1px solid #e5e7eb;border-radius:14px;padding:12px;}
	.dc-preview-box .dc-preview-title {font-weight:700;margin-bottom:6px;}
	.dc-preview-box .dc-preview-card {width:100%;max-width:600px;aspect-ratio:0.7;border:1px dashed #cbd5e1;border-radius:18px;background:#fff;overflow:hidden;position:relative;margin:0 auto;}
	.dc-theme-select {margin-bottom:10px;}
	.dc-preview-box .dc-preview-card object {
		width:26px;
		height:26px;
		vertical-align:middle;
		display:inline-block;
	}
	</style>
	<div class="dc-user-main">
		<h2 class="dc-user-title">Create your digital card</h2>
		<div class="dc-user-grid">
			<form id="dcUserForm" class="dc-user-form" method="post" enctype="multipart/form-data" autocomplete="off">
				<?php wp_nonce_field('dc_card_nonce', 'dc_card_nonce'); ?>
				<input type="hidden" name="dc_design_json" id="dc_design_json" value="">
				<input type="hidden" name="no_redirect" value="1">
				<div class="dc-row">
					<div>
						<label>Full name *</label>
						<input type="text" name="dc_name" id="dc_name" required>
					</div>
					<div>
						<label>Function *</label>
						<input type="text" name="dc_title" id="dc_job" required>
					</div>
				</div>
				<div class="dc-row">
					<div>
						<label>Phone *</label>
						<input type="tel" name="dc_phone" id="dc_phone" required>
					</div>
					<div>
						<label>Email *</label>
						<input type="email" name="dc_email" id="dc_email" required>
					</div>
				</div>
				<div>
					<label>Address</label>
					<textarea name="dc_address" id="dc_address" rows="3"></textarea>
				</div>
				<div class="dc-row">
					<div>
						<label>Website</label>
						<input type="url" name="dc_website" id="dc_website">
					</div>
					<div>
						<label>LinkedIn</label>
						<input type="url" name="dc_linkedin" id="dc_linkedin">
					</div>
				</div>
				<div class="dc-row">
					<div>
						<label>Company logo</label>
						<input type="file" name="dc_company_logo" id="dc_logo" accept="image/*" onchange="previewImageFr(event,'logo-preview')">
					</div>
					<div>
						<label>Personal photo</label>
						<input type="file" name="dc_personal_photo" id="dc_photo" accept="image/*" onchange="previewImageFr(event,'photo-preview')">
					</div>
				</div>
				<div class="dc-row3">
					<div><label>Instagram</label><input type="url" name="dc_instagram" id="dc_instagram"></div>
					<div><label>Telegram</label><input type="url" name="dc_telegram" id="dc_telegram"></div>
					<div><label>WhatsApp</label><input type="url" name="dc_whatsapp" id="dc_whatsapp"></div>
				</div>
				<div class="dc-row3">
					<div><label>GitHub</label><input type="url" name="dc_github" id="dc_github"></div>
					<div><label>Facebook</label><input type="url" name="dc_facebook" id="dc_facebook"></div>
					<div><label>Other</label><input type="url" name="dc_other" id="dc_other"></div>
				</div>
				<label class="dc-theme-select">Theme
					<select id="dc-theme" name="dc_theme" onchange="drawDCPreview()">
						<option value="luxe">Luxe Navy/Gold</option>
						<option value="white">Classic White</option>
						<option value="black">Elegant Black</option>
						<option value="brown">Brown Pro</option>
					</select>
				</label>
				<div class="dc-actions">
					<button type="submit" class="button button-primary" id="dcNextBtn" style="background:#2563eb;color:#fff;border:none;border-radius:8px;padding:12px 20px;">Next</button>
					<label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
						<input type="checkbox" id="want-physical-card">
						<span>Physical Card</span>
					</label>
					<a id="btnViewCard" href="#" target="_blank" style="display:none;background:#10b981;color:#fff;border:none;border-radius:8px;padding:12px 16px;text-decoration:none;">Afficher la carte</a>
				</div>
				<div id="dcSavedLink" style="display:none;margin-top:8px;color:#374151;font-weight:600"></div>
			</form>

			<div class="dc-preview-box">
				<div class="dc-preview-title">Preview</div>
				<div id="dcPreview" class="dc-preview-card">
					<div id="dcPreInner" style="position:absolute;inset:0;padding:12px"></div>
				</div>
			</div>
		</div>
	</div>
	<script>
	const dcIcons = <?php echo json_encode($icons); ?>;
	function getFile(id) {
		const el=document.getElementById(id);
		return (el && el.files && el.files[0]) ? URL.createObjectURL(el.files[0]) : '';
	}
	function drawDCPreview() {
		const theme   = document.getElementById("dc-theme")?.value || "luxe";
		const nm      = document.getElementById('dc_name')?.value || 'First Name Last Name';
		const tl      = document.getElementById('dc_job')?.value || 'Title';
		const em      = document.getElementById('dc_email')?.value || '';
		const ph      = document.getElementById('dc_phone')?.value || '';
		const ww      = document.getElementById('dc_website')?.value || '';
		const ad      = document.getElementById('dc_address')?.value || '';
		const logo    = getFile('dc_logo');
		const photo   = getFile('dc_photo');
		const themeStyles = {
  			luxe:   { icon: "#FFD600", bg: "#fff", border: "#FFD600" },
  			white:  { icon: "#2563eb", bg: "#e5e7eb", border: "#2563eb" },
  			black:  { icon: "#fff",    bg: "#222",   border: "#fff" },
  			brown:  { icon: "#c49a6c", bg: "#fff",   border: "#c49a6c" }
		};
		let style = themeStyles[theme] || themeStyles.luxe;
		const socials = {
			instagram: document.getElementById('dc_instagram')?.value,
			linkedin:  document.getElementById('dc_linkedin')?.value,
			facebook:  document.getElementById('dc_facebook')?.value,
			whatsapp:  document.getElementById('dc_whatsapp')?.value,
			telegram:  document.getElementById('dc_telegram')?.value,
			github:    document.getElementById('dc_github')?.value,
			other:     document.getElementById('dc_other')?.value
		};
		let card = '';
		const themeColors = {
			luxe: '#FFD600',
			white: '#2563eb',
			black: '#fff',
			brown: '#c49a6c'
		};
		let svgColor = themeColors[theme] || '#FFD600';
		function renderIcon(src, iconColor, bgColor, borderColor) {
  		return `
    	<div style="
      		width:38px;height:38px;
      		border:2px solid ${borderColor};
      		background:${bgColor};
      		border-radius:50%;
      		display:flex;align-items:center;justify-content:center;
      		box-sizing:border-box;">
      		<object data="${src}" type="image/svg+xml" style="width:24px;height:24px;color:${iconColor};"></object>
    	</div>
  		`;
		}

		if(theme==='luxe'){
			card += `<div style="background:#0c1c3d;border-radius:22px;overflow:hidden;position:relative;height:100%;min-height:100%;padding-bottom:16px;">
				${logo?`<img src="${logo}" style="width:100%;max-height:260px;object-fit:cover;">`:""}
				${photo?`<img src="${photo}" style="position:absolute;top:25px;right:24px;width:150px;height:150px;border-radius:50%;border:4px solid #f5d37c;object-fit:cover;">`:""}
				<div style="margin:106px 0 0 22px;color:#f5d37c;font-size:26px;font-weight:800;">${nm}</div>
				<div style="margin:0 0 0 22px;color:#f5d37c;font-size:18px;font-style:italic;">${tl}</div>
				<div style="margin:0 0 0 22px;color:#f5d37c;font-size:18px;">${ad}</div>
				<div style="margin:2px 22px 0 22px;background:#fff;color:#222;padding:12px 16px;border-radius:12px;">${ww}</div>
				<div style="margin:2px 22px 0 22px;background:#fff;color:#222;padding:12px 16px;border-radius:12px;">${em}</div>
				<div style="margin:2px 22px 0 22px;background:#fff;color:#222;padding:12px 16px;border-radius:12px;">${ph}</div>
				<div style="margin:8px 22px 0 22px;display:flex;gap:8px;flex-wrap:wrap;">
					${Object.entries(socials).map(([n,u])=>u?renderIcon(dcIcons[n], style.icon, style.bg, style.border):'').join('')}
				</div>
			</div>`;
		} else if(theme==='white'){
			card += `<div style="background:#fff;border-radius:22px;overflow:hidden;position:relative;height:100%;min-height:100%;padding-bottom:16px;">
				${logo?`<img src="${logo}" style="width:100%;max-height:250px;object-fit:cover;">`:""}
				${photo?`<img src="${photo}" style="position:absolute;top:175px;left:60px;width:124px;height:124px;border-radius:50%;border:3px solid #e5e7eb;object-fit:cover;">`:""}
				<div style="margin-top:122px;text-align:center;font-size:26px;font-weight:800;color:#1c314d;">${nm}</div>
				<div style="text-align:center;font-size:20px;color:#374151;">${tl}</div>
				<div style="text-align:center;font-size:20px;">${ad}</div>
				<div style="margin-top:4px;text-align:center;background:#f8fafc;color:#1c314d;padding:14px 16px;">${ww}</div>
				<div style="margin-top:4px;text-align:center;background:#f8fafc;color:#1c314d;padding:14px 16px;">${em}</div>
				<div style="margin-top:4px;text-align:center;background:#f8fafc;color:#1c314d;padding:14px 16px;">${ph}</div>
				<div style="margin:8px 0 0 0;display:grid;grid-template-columns:repeat(3,1fr);gap:8px 6px;justify-items:center;">
					${Object.entries(socials).map(([n,u])=>u?renderIcon(dcIcons[n], style.icon, style.bg, style.border):'').join('')}
				</div>
			</div>`;
		} else if(theme==='black'){
			card += `<div style="background:#18191a;border-radius:22px;overflow:hidden;position:relative;height:100%;min-height:100%;padding-bottom:16px;">
				${logo?`<div style="position:relative;width:100%;max-height:240px;overflow:hidden;"><img src="${logo}" style="width:130%;height:195px;object-fit:cover;object-position:center;"><div style="position:absolute;bottom:0;left:0;width:100%;height:70px;background:linear-gradient(130deg,#18191a 60%,transparent 100%);"></div></div>`:""}
				${photo?`<img src="${photo}" style="position:absolute;top:220px;left:50%;transform:translateX(-50%);width:140px;height:140px;border-radius:50%;border:6px solid #fff;object-fit:cover;">`:""}
				<div style="position:absolute;left:36px;top:140px;z-index:4;text-shadow:0 2px 12px rgba(0,0,0,0.24);font-size:26px;font-weight:bold;">${nm}</div>
				<div style="position:absolute;left:36px;top:185px;z-index:4;text-shadow:0 2px 12px rgba(0,0,0,0.24);font-size:22px;">${tl}</div>
				<div style="position:absolute;left:36px;top:215px;z-index:4;text-shadow:0 2px 12px rgba(0,0,0,0.24);font-size:22px;">${ad}</div>
				<div style="margin-top:260px;text-align:center;background:#222;color:#fff;padding:18px 18px;">${ww}</div>
				<div style="margin-top:4px;text-align:center;background:#222;color:#fff;padding:18px 18px;">${em}</div>
				<div style="margin-top:4px;text-align:center;background:#222;color:#fff;padding:18px 18px;">${ph}</div>
				<div style="margin:12px 0 0 0;display:flex;gap:8px;flex-wrap:wrap;justify-content:center;">
					${Object.entries(socials).map(([n,u])=>u?renderIcon(dcIcons[n], style.icon, style.bg, style.border):'').join('')}
				</div>
			</div>`;
		} else if(theme==='brown'){
			card += `<div style="background:#7c6653;border-radius:22px;overflow:hidden;position:relative;height:100%;min-height:100%;padding-bottom:16px;">
				${logo?`<img src="${logo}" style="width:94%;max-height:230px;object-fit:cover;object-position:center;margin-top:18px;margin-left:3%;">`:""}
				${photo?`<img src="${photo}" style="position:absolute;top:178px;left:50%;transform:translateX(-50%);width:109px;height:109px;border-radius:18px;border:4px solid #fff;object-fit:cover;">`:""}
				<div style="margin-top:50px;text-align:center;font-size:30px;font-weight:900;color:#fff;">${nm}</div>
				<div style="text-align:center;font-size:26px;color:#fff;">${tl}</div>
				<div style="text-align:center;font-size:26px;color:#fff;">${ad}</div>
				<div style="margin-top:8px;text-align:center;background:#fff;color:#7c6653;padding:15px 17px;border-radius:18px;">${ww}</div>
				<div style="margin-top:4px;text-align:center;background:#fff;color:#7c6653;padding:15px 17px;border-radius:18px;">${em}</div>
				<div style="margin-top:4px;text-align:center;background:#fff;color:#7c6653;padding:15px 17px;border-radius:18px;">${ph}</div>
				<div style="margin:12px 0 0 0;display:flex;gap:8px;flex-wrap:wrap;justify-content:center;">
					${Object.entries(socials).map(([n,u])=>u?renderIcon(dcIcons[n], style.icon, style.bg, style.border):'').join('')}
				</div>
			</div>`;
		}
		document.getElementById("dcPreInner").innerHTML = card;
	}
	document.querySelectorAll('.dc-user-form input,.dc-user-form textarea,.dc-user-form select').forEach(el=>{
		el.addEventListener('input', drawDCPreview);
	});
	drawDCPreview();

	document.getElementById('dcUserForm').addEventListener('submit', function(e){
		e.preventDefault();
		const fd = new FormData(this);
		fd.append('action','dc_create_card');
		fetch('<?php echo admin_url('admin-ajax.php'); ?>', { method:'POST', body:fd, credentials:'same-origin' })
		.then(r=>r.json()).then(d=>{
			if (!d || d.success !== true) {
    const html  = d && (d.html || (d.data && d.data.html));
    const title = (d && (d.title || (d.data && d.data.title))) || 'Limite atteinte';
    const box = document.getElementById('dcSavedLink');
    if (box && html) {
      box.innerHTML = html;
      box.style.display = 'block';
      box.scrollIntoView({behavior:'smooth'});
    } else {
      alert(title);
    }
    return;
  }
			const view = d.data.view_url || '';
			try { sessionStorage.setItem('msp_business_card_url', view); } catch(e){}
			const wantPhysical = document.getElementById('want-physical-card')?.checked === true;
			if (wantPhysical) { window.location.href = '/card-customizer'; return; }
			let ret = '';
			try { ret = sessionStorage.getItem('msp_return_to_ar') || ''; } catch(e){}
			if (ret) { window.location.href = ret; return; }
			if (document.referrer && document.referrer.indexOf('/ar-form') !== -1) { history.back(); return; }
			window.location.href = '<?php echo esc_url(home_url('/ar-form')); ?>';
		});
	});
	function previewImageFr(event, targetId) {
		const reader = new FileReader();
		reader.onload = function() {
			let img = document.getElementById(targetId);
			if (!img) {
				img = document.createElement("img");
				img.id = targetId;
				img.style.display = "none";
				document.body.appendChild(img);
			}
			img.src = reader.result;
		}
		reader.readAsDataURL(event.target.files[0]);
	}
	</script>
	<?php return ob_get_clean();
});


// AJAX pour l’aperçu en direct
add_action('wp_ajax_dc_live_preview', 'dc_live_preview');
add_action('wp_ajax_nopriv_dc_live_preview', 'dc_live_preview');
function dc_live_preview() {
    echo dc_render_card_preview($_POST);
    wp_die();
}

add_action('wp_ajax_dc_create_card', 'dc_create_card_handler');
function dc_create_card_handler() {
	if (!wp_verify_nonce($_POST['dc_card_nonce'] ?? '', 'dc_card_nonce')) wp_send_json_error('Erreur de sécurité');
	if (!msp_is_user_logged_in()) wp_send_json_error('Utilisateur non connecté');
	$user_id = get_current_user_id();
	$name = sanitize_text_field($_POST['dc_name'] ?? ''); $title = sanitize_text_field($_POST['dc_title'] ?? '');
	$phone = sanitize_text_field($_POST['dc_phone'] ?? ''); $email = sanitize_email($_POST['dc_email'] ?? '');
	$address = sanitize_textarea_field($_POST['dc_address'] ?? ''); $website = esc_url_raw($_POST['dc_website'] ?? '');
	$linkedin = esc_url_raw($_POST['dc_linkedin'] ?? ''); $design = wp_unslash($_POST['dc_design_json'] ?? '');
	if (!$name || !$title || !$phone || !$email) wp_send_json_error('Veuillez remplir tous les champs obligatoires');
	$company_logo = ''; $personal_photo = '';
	if (!empty($_FILES['dc_company_logo']['name'])) { $u = wp_handle_upload($_FILES['dc_company_logo'], ['test_form' => false]); if (!isset($u['error'])) $company_logo = $u['url']; }
	if (!empty($_FILES['dc_personal_photo']['name'])) { $u = wp_handle_upload($_FILES['dc_personal_photo'], ['test_form' => false]); if (!isset($u['error'])) $personal_photo = $u['url']; }
	$post_id = wp_insert_post([
		'post_title'  => $name . ' - ' . $title,
		'post_content'=> '',
		'post_status' => 'publish',
		'post_type'   => 'ecard_digital_card',
		'post_author' => $user_id
	]);
	if (is_wp_error($post_id)) wp_send_json_error('Erreur lors de la création de la carte');
	update_post_meta($post_id, 'dc_name', $name);
	update_post_meta($post_id, 'dc_title', $title);
	update_post_meta($post_id, 'dc_phone', $phone);
	update_post_meta($post_id, 'dc_email', $email);
	update_post_meta($post_id, 'dc_address', $address);
	update_post_meta($post_id, 'dc_website', $website);
	update_post_meta($post_id, 'dc_linkedin', $linkedin);
	update_post_meta($post_id, 'dc_company_logo', $company_logo);
	update_post_meta($post_id, 'dc_personal_photo', $personal_photo);
	update_post_meta($post_id, 'dc_user_id', $user_id);
	update_post_meta($post_id, 'dc_created_at', current_time('mysql'));
	if (!empty($design)) update_post_meta($post_id, 'dc_design_json', $design);
	msp_track_card_action($post_id, $user_id, 'card_created');
	msp_chat_send_invoice_message($user_id, $post_id, [ 'name'=>$name, 'email'=>$email, 'phone'=>$phone ]);
	$view_url = msp_get_page_url_by_slug('card-view') . '?card_id=' . $post_id;
	$ar_url = msp_get_page_url_by_slug('ar-form') . '?card_id=' . $post_id;
	if (!empty($_POST['no_redirect'])) {
		wp_send_json_success(['view_url'=>$view_url,'ar_url'=>$ar_url]);
	} else {
		wp_send_json_success(['redirect_url'=>$ar_url, 'message'=>'Carte créée avec succès']);
	}
}

/* Dashboard */
add_shortcode('msp_user_dashboard', function () {
	msp_redirect_to_login();
	$user_id = get_current_user_id();
	$user = wp_get_current_user();

	// بخش آمار کارت با کلیک هر شبکه اجتماعی و لینک
	if (isset($_GET['stats_card']) && intval($_GET['stats_card'])) {
		$card_id = intval($_GET['stats_card']);
		if (intval(get_post_field('post_author', $card_id)) !== $user_id) {
			return '<div style="max-width:900px;margin:24px auto;background:#fff;border-radius:12px;padding:16px;">Accès refusé.</div>';
		}
		global $wpdb;
		$table = $wpdb->prefix . 'digital_card_analytics';
		// آمار کلیک هر لینک
		$clicks = $wpdb->get_results($wpdb->prepare(
			"SELECT action_type, COUNT(*) as cnt FROM $table WHERE card_id=%d AND action_type LIKE 'clicked_%%' GROUP BY action_type",
			$card_id
		));
		$total_clicks = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE card_id=%d AND action_type LIKE 'clicked_%%'", $card_id));
		$last_clicks = $wpdb->get_results($wpdb->prepare(
			"SELECT action_type, ip_address, created_at FROM $table WHERE card_id=%d AND action_type LIKE 'clicked_%%' ORDER BY created_at DESC LIMIT 20",
			$card_id
		));
		ob_start(); ?>
		<div style="max-width:700px;margin:32px auto;background:#fff;padding:24px;border-radius:16px;box-shadow:0 8px 32px rgba(0,0,0,.09)">
			<h2 style="margin:0 0 10px;color:#111827">Statistiques carte digitale #<?php echo $card_id; ?></h2>
			<p style="margin:0 0 18px;color:#555">Nombre de clics sur chaque lien de la carte.</p>
			<div style="background:#f1f5f9;border-radius:8px;padding:14px 18px;display:inline-block;margin-bottom:22px;">
				<div style="font-size:18px;font-weight:700;color:#2563eb">Clics totaux</div>
				<div style="font-size:32px;font-weight:800;margin-top:6px;"><?php echo intval($total_clicks); ?></div>
			</div>
			<h3 style="margin:18px 0 8px;font-size:18px;color:#374151">Clics par lien</h3>
			<table style="width:100%;border-collapse:collapse;">
				<thead><tr style="background:#f8fafc">
					<th style="text-align:left;padding:8px;">Lien</th>
					<th style="text-align:left;padding:8px;">Nombre de clics</th>
				</tr></thead>
				<tbody>
				<?php foreach($clicks as $row):
					$link = str_replace('clicked_', '', $row->action_type);
					$label = [
						'instagram' => 'Instagram',
						'telegram' => 'Telegram',
						'whatsapp' => 'WhatsApp',
						'website' => 'Site Web',
						'phone' => 'Téléphone',
						'email' => 'E-mail',
						'linkedin' => 'LinkedIn',
						'github' => 'GitHub',
						'facebook' => 'Facebook',
						'other' => 'Autre',
					][$link] ?? ucfirst($link);
				?>
					<tr>
						<td style="padding:8px;border-bottom:1px solid #e5e7eb;"><?php echo esc_html($label); ?></td>
						<td style="padding:8px;border-bottom:1px solid #e5e7eb;"><?php echo intval($row->cnt); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<h3 style="margin:18px 0 8px;font-size:18px;color:#374151">Clics par lien</h3>
<table id="clic-table" style="width:100%;border-collapse:collapse;">
	<thead><tr style="background:#f8fafc">
		<th style="text-align:left;padding:8px;">Lien</th>
		<th style="text-align:left;padding:8px;">Nombre de clics</th>
	</tr></thead>
	<tbody>
	<?php
	$labels = [];
	$values = [];
	foreach($clicks as $row):
		$link = str_replace('clicked_', '', $row->action_type);
		$label = [
			'instagram' => 'Instagram',
			'telegram' => 'Telegram',
			'whatsapp' => 'WhatsApp',
			'website' => 'Site Web',
			'phone' => 'Téléphone',
			'email' => 'E-mail',
			'linkedin' => 'LinkedIn',
			'github' => 'GitHub',
			'facebook' => 'Facebook',
			'other' => 'Autre',
		][$link] ?? ucfirst($link);
		$labels[] = $label;
		$values[] = intval($row->cnt);
	?>
		<tr>
			<td style="padding:8px;border-bottom:1px solid #e5e7eb;"><?php echo esc_html($label); ?></td>
			<td style="padding:8px;border-bottom:1px solid #e5e7eb;"><?php echo intval($row->cnt); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<div style="margin:22px 0;">
	<canvas id="clicChart" style="max-width:100%;"></canvas>
</div>
		<?php
		return ob_get_clean();
	}

	$cards = get_posts([
		'post_type' => 'ecard_digital_card',
		'author' => $user_id,
		'posts_per_page' => -1,
		'post_status' => 'publish'
	]);

	ob_start(); ?>
	<style>
	.msp-dashboard {max-width:1200px;margin:0 auto;padding:20px;}
	.msp-cards-grid {display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:20px;align-items:stretch;padding:20px;}
	@media (max-width:700px){.msp-cards-grid{grid-template-columns:1fr;gap:14px;padding:10px;}}
	.card-box {border:1px solid #e5e7eb;border-radius:12px;padding:14px;display:flex;flex-direction:column;gap:10px;min-height:220px;background:#f9fafb;}
	.card-title {font-size:19px;font-weight:800;margin-bottom:2px;}
	.card-fn {color:#374151;font-size:15px;}
	.card-info {display:grid;grid-template-columns:1fr 1fr;gap:8px;font-size:13px;margin-top:10px;}
	.card-btns {display:flex;gap:8px;flex-wrap:wrap;}
	.card-btn {padding:7px 15px;border-radius:7px;font-weight:700;text-decoration:none;display:inline-block;font-size:13px;border:none;cursor:pointer;}
	.btn-blue {background:#2563eb;color:#fff;}
	.btn-orange {background:#f59e0b;color:#fff;}
	.btn-black {background:#111827;color:#fff;}
	.btn-purple {background:#8b5cf6;color:#fff;}
	.btn-cyan {background:#0ea5e9;color:#fff;}
	.btn-green {background:#10b981;color:#fff;}
	.btn-red {background:#ef4444;color:#fff;}
	.btn-stats {background:#059669;color:#fff;}
	.card-checkbox {position:absolute;top:12px;left:12px;transform:scale(1.2);}
	@media (max-width:600px){
		.card-title{font-size:16px;}
		.card-fn{font-size:13px;}
		.card-btn{padding:7px 9px;font-size:12px;}
		.card-info{font-size:11px;}
	}
	</style>
	<div class="msp-dashboard">
		<div style="background:#fff;border-radius:12px;box-shadow:0 4px 6px rgba(0,0,0,.1);padding:24px;margin-bottom:24px;">
			<h1 style="margin:0 0 8px;color:#1f2937;font-size:28px;">Tableau de bord</h1>
			<p style="margin:0;color:#6b7280;">Bienvenue, <?php echo esc_html($user->display_name); ?></p>
		</div>

		<div style="background:#fff;border-radius:12px;box-shadow:0 4px 6px rgba(0,0,0,.1);overflow:hidden;">
			<div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #e5e7eb;padding:20px;">
				<h2 style="margin:0;color:#1f2937;">Mes cartes digitales</h2>
				<div style="display:flex;gap:10px;">
					<a href="<?php echo esc_url(msp_get_page_url_by_slug('digital-card')); ?>" class="card-btn btn-blue">+ Nouvelle carte</a>
					<button id="btnBulkEdit" class="card-btn btn-orange">Édition groupée</button>
				</div>
			</div>
			<?php if (empty($cards)): ?>
				<div style="text-align:center;padding:40px;color:#6b7280;">Aucune carte pour le moment.</div>
			<?php else: ?>
				<form id="bulkEditForm">
				<div class="msp-cards-grid">
					<?php foreach ($cards as $card): ?>
						<div class="card-box" style="position:relative;">
							<input type="checkbox" class="card-checkbox" name="bulk_cards[]" value="<?php echo esc_attr($card->ID); ?>">
							<div>
								<span class="card-title"><?php echo esc_html(get_post_meta($card->ID, 'dc_name', true)); ?></span>
								<span class="card-fn"><?php echo esc_html(get_post_meta($card->ID, 'dc_title', true)); ?></span>
							</div>
							<div class="card-btns">
								<a href="<?php echo esc_url(msp_get_page_url_by_slug('card-view').'?card_id='.$card->ID); ?>" class="card-btn btn-blue" target="_blank">Voir</a>
								<a href="#" class="card-btn btn-purple msp-edit-dc" data-card-id="<?php echo $card->ID; ?>">Modifier</a>
								<a href="#" class="card-btn btn-cyan msp-edit-ar" data-card-id="<?php echo $card->ID; ?>">Modifier AR</a>
								<a href="<?php echo esc_url(add_query_arg(['stats_card'=>$card->ID], msp_get_page_url_by_slug('dashboard'))); ?>" class="card-btn btn-stats">Statistiques</a>
								<a href="#" class="card-btn btn-red delete-card-btn" data-card-id="<?php echo $card->ID; ?>">Supprimer</a>
							</div>
							<div class="card-info">
								<div><span style="color:#6b7280;">Téléphone:</span><br><?php echo esc_html(get_post_meta($card->ID, 'dc_phone', true)); ?></div>
								<div><span style="color:#6b7280;">Adresse:</span><br><?php echo esc_html(get_post_meta($card->ID, 'dc_email', true)); ?></div>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
				</form>
			<?php endif; ?>
		</div>
	</div>

	<!-- Bulk Edit Modal -->
	<div id="bulkEditModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.25);z-index:99999;align-items:center;justify-content:center;">
		<div style="width:min(400px,90vw);background:#fff;border-radius:14px;box-shadow:0 10px 40px rgba(0,0,0,.13);padding:24px;">
			<h2 style="margin:0 0 14px;color:#111827;">Édition groupée cartes digitales</h2>
			<form id="bulkEditCardsForm">
				<input type="hidden" name="action" value="bulk_edit_cards">
				<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
					<div><label>Instagram</label><input type="text" name="bulk_instagram" class="regular-text" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:8px;"></div>
					<div><label>Telegram</label><input type="text" name="bulk_telegram" class="regular-text" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:8px;"></div>
					<div><label>WhatsApp</label><input type="text" name="bulk_whatsapp" class="regular-text" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:8px;"></div>
					<div><label>Site Web</label><input type="text" name="bulk_website" class="regular-text" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:8px;"></div>
					<div><label>Téléphone</label><input type="text" name="bulk_phone" class="regular-text" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:8px;"></div>
					<div><label>E-mail</label><input type="text" name="bulk_email" class="regular-text" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:8px;"></div>
					<div><label>LinkedIn</label><input type="text" name="bulk_linkedin" class="regular-text" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:8px;"></div>
					<div><label>GitHub</label><input type="text" name="bulk_github" class="regular-text" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:8px;"></div>
					<div><label>Facebook</label><input type="text" name="bulk_facebook" class="regular-text" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:8px;"></div>
					<div><label>Autre</label><input type="text" name="bulk_other" class="regular-text" style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:8px;"></div>
				</div>
				<div style="margin-top:10px;display:flex;gap:10px;justify-content:flex-end;">
					<button type="button" id="bulkEditCancel" style="background:#e5e7eb;color:#111827;border:none;border-radius:8px;padding:8px 16px;font-weight:600;">Annuler</button>
					<button type="submit" style="background:#2563eb;color:#fff;border:none;border-radius:8px;padding:8px 16px;font-weight:600;">Appliquer</button>
				</div>
			</form>
			<div id="bulkEditMsg" style="margin-top:10px;color:#ef4444;display:none;"></div>
		</div>
	</div>


	<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
	<script>
	// Suppression carte digitale
	document.addEventListener('DOMContentLoaded', function(){
  var canvas = document.getElementById('clicChart');
  if (!canvas) return;
  var ctx = canvas.getContext('2d');
  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: <?php echo json_encode($labels ?? []); ?>,
      datasets: [{
        label: 'Nombre de clics',
        data: <?php echo json_encode($values ?? []); ?>,
        backgroundColor: ['#2563eb','#059669','#8b5cf6','#f59e0b','#ef4444','#0ea5e9','#111827','#10b981','#374151','#e5e7eb'],
        borderRadius: 6
      }]
    },
    options: {
      responsive: true,
      plugins: { legend: {display: false}, title: {display: true, text: 'Statistiques de clics par lien'} },
      scales: { y: {beginAtZero:true, ticks:{stepSize:1}} }
    }
  });
});
	document.querySelectorAll('.delete-card-btn').forEach(btn => {
		btn.addEventListener('click', function(e){
			e.preventDefault();
			if (!confirm('Voulez-vous vraiment supprimer cette carte ?')) return;
			const cardId = this.getAttribute('data-card-id');
			const fd = new FormData();
			fd.append('action','delete_digital_card');
			fd.append('card_id', cardId);
			fetch('<?php echo admin_url('admin-ajax.php'); ?>', {method:'POST',body:fd,credentials:'same-origin'})
			.then(r=>r.json()).then(j=>{
				if(j && j.success){ location.reload(); }
				else alert((j && j.data) ? j.data : 'Erreur lors de la suppression');
			});
		});
	});

	// Bulk Edit
	const bulkModal = document.getElementById('bulkEditModal');
	document.getElementById('btnBulkEdit').onclick = function(){
		const checked = Array.from(document.querySelectorAll('.card-checkbox')).filter(c => c.checked);
		if (checked.length === 0) { alert("Sélectionnez au moins une carte."); return; }
		bulkModal.style.display='flex'; document.body.style.overflow='hidden';
	};
	document.getElementById('bulkEditCancel').onclick = function(e){
		e.preventDefault(); bulkModal.style.display='none'; document.body.style.overflow='';
	};
	document.getElementById('bulkEditCardsForm').onsubmit = function(e){
		e.preventDefault();
		const checked = Array.from(document.querySelectorAll('.card-checkbox')).filter(c => c.checked);
		if(checked.length===0){ alert('Aucune carte sélectionnée !'); return; }
		const ids = checked.map(c => c.value);
		const fields = ['instagram','telegram','whatsapp','website','phone','email','linkedin','github','facebook','other'];
		const data = {};
		fields.forEach(f=>{
			const v = document.getElementsByName('bulk_'+f)[0].value.trim();
			if(v) data[f]=v;
		});
		if(Object.keys(data).length===0){ alert('Remplissez au moins un champ à éditer.'); return; }
		const fd = new FormData();
		fd.append('action','bulk_edit_cards');
		fd.append('card_ids', JSON.stringify(ids));
		fd.append('fields', JSON.stringify(data));
		fetch('<?php echo admin_url('admin-ajax.php'); ?>', {method:'POST',body:fd,credentials:'same-origin'})
		.then(r=>r.json()).then(j=>{
			if(j && j.success){ bulkModal.style.display='none'; document.body.style.overflow=''; location.reload();}
			else {
				document.getElementById('bulkEditMsg').textContent = (j && j.data) ? j.data : 'Erreur édition groupée';
				document.getElementById('bulkEditMsg').style.display='block';
			}
		});
	};
	</script>
	<?php return ob_get_clean();
});

// AJAX: Suppression carte digitale
add_action('wp_ajax_delete_digital_card', function(){
	if(!is_user_logged_in()) wp_send_json_error('Non authentifié');
	$card_id = intval($_POST['card_id']??0);
	if(!$card_id) wp_send_json_error('Carte invalide');
	$user_id = get_current_user_id();
	if(intval(get_post_field('post_author',$card_id))!==$user_id) wp_send_json_error('Accès refusé');
	wp_delete_post($card_id, true);
	wp_send_json_success(['ok'=>true]);
});

// AJAX: Édition groupée cartes
add_action('wp_ajax_bulk_edit_cards', function(){
	if(!is_user_logged_in()) wp_send_json_error('Non authentifié');
	$user_id = get_current_user_id();
	$ids = json_decode(stripslashes($_POST['card_ids']??'[]'), true);
	$fields = json_decode(stripslashes($_POST['fields']??'{}'), true);
	if(!is_array($ids)||empty($ids)||!is_array($fields)||empty($fields)) wp_send_json_error('Données invalides');
	$meta_map = [
		'instagram' => 'dc_instagram',
		'telegram'  => 'dc_telegram',
		'whatsapp'  => 'dc_whatsapp',
		'website'   => 'dc_website',
		'phone'     => 'dc_phone',
		'email'     => 'dc_email',
		'linkedin'  => 'dc_linkedin',
		'github'    => 'dc_github',
		'facebook'  => 'dc_facebook',
		'other'     => 'dc_other',
	];
	foreach($ids as $card_id){
		$card_id = intval($card_id);
		if(!$card_id) continue;
		if(intval(get_post_field('post_author',$card_id))!==$user_id) continue;
		foreach($fields as $k=>$v){
			if(isset($meta_map[$k])) update_post_meta($card_id, $meta_map[$k], $v);
		}
	}
	wp_send_json_success(['ok'=>true]);
});

/* Stamp customizer container */
add_shortcode('stamp_customizer_iframe', function() {
	$product_id = isset($_GET['product_id']) ? intval($_GET['product_id']) : 0;
	$bp = $qp = $lp = $lnp = $fp = $cp = 0;

	if ($product_id && function_exists('wc_get_product')) {
		$product = wc_get_product($product_id);
		if ($product) {
			$bp = (float) $product->get_price();
			$qp = (float) get_post_meta($product_id, '_msp_price_qr', true);
			$lp = (float) get_post_meta($product_id, '_msp_price_logo', true);
			$lnp= (float) get_post_meta($product_id, '_msp_price_text_line', true);
			$fp = (float) get_post_meta($product_id, '_msp_price_frame', true);
			$cp = (float) get_post_meta($product_id, '_msp_price_curve_text', true);
		}
	}

	$iframe_url = add_query_arg([
		'bp'=>$bp,'qp'=>$qp,'lp'=>$lp,'lnp'=>$lnp,'fp'=>$fp,'cp'=>$cp,
		'pid'=>$product_id,'ajax'=>admin_url('admin-ajax.php')
	], msp_assets_url('customizer.html'));

	ob_start(); ?>
	<div style="max-width:1200px;margin:0 auto;padding:20px;">

		<?php if ($product_id && function_exists('wc_get_product')):
			$product = wc_get_product($product_id);
			if ($product):
				$image = get_the_post_thumbnail_url($product_id, 'large');
				$desc  = wpautop(wp_kses_post($product->get_description()));
				$title = esc_html($product->get_title());
				$price_html = $product->get_price_html();
				$price_base = (float) $product->get_price();

				$bp = $price_base;
				$qp = (float) get_post_meta($product_id, '_msp_price_qr', true);
				$lp = (float) get_post_meta($product_id, '_msp_price_logo', true);
				$lnp= (float) get_post_meta($product_id, '_msp_price_text_line', true);
				$fp = (float) get_post_meta($product_id, '_msp_price_frame', true);
				$cp = (float) get_post_meta($product_id, '_msp_price_curve_text', true);
				?>
				<div style="display:flex;gap:16px;align-items:center;margin-bottom:16px">
					<?php if ($image): ?>
						<img src="<?php echo esc_url($image); ?>" alt="<?php echo $title; ?>" style="width:140px;height:140px;object-fit:cover;border-radius:8px;border:1px solid #eee" />
					<?php endif; ?>
					<div>
						<h2 style="margin:0 0 8px 0"><?php echo $title; ?></h2>
						<?php if ($price_html): ?><div style="font-weight:bold;color:#0a7"><?php echo $price_html; ?></div><?php endif; ?>
						<div style="color:#444;max-width:700px"><?php echo $desc; ?></div>
					</div>
				</div>
		<?php endif; endif; ?>

		<iframe id="mspStampIframe" src="<?php echo esc_url($iframe_url); ?>" style="width:100%;height:800px;border:none;border-radius:12px;box-shadow:0 4px 10px rgba(0,0,0,.06);"></iframe>
		<div id="mspSavingOverlay" style="display:none;position:fixed;inset:0;background:rgba(17,24,39,.55);z-index:99999;align-items:center;justify-content:center;">
		<div style="background:rgb(17, 104, 110);padding:16px 20px;border-radius:10px;box-shadow:0 10px 30px rgba(0,0,0,.25);display:flex;gap:10px;align-items:center;">
      <div style="width:18px;height:18px;border:3px solid rgb(25, 2, 63);border-top-color:rgb(255, 255, 255);border-radius:50%;animation:spin 0.9s linear infinite;"></div>
      <span style="font-weight:700;color:#111827">Veuillez patienter...</span>
    </div>
</div>
<style>@keyframes spin{to{transform:rotate(360deg)}}</style>

		<?php
		$price_base = (!empty($product) && is_a($product,'WC_Product')) ? (float) $product->get_price() : 0;
		$ink_map   = msp_parse_kv_lines_to_map(json_decode(get_option('msp_stamp_price_ink_map','[]'), true));
		$shape_map = msp_parse_kv_lines_to_map(json_decode(get_option('msp_stamp_price_shape_map','[]'), true));
		$size_map  = msp_parse_kv_lines_to_map(json_decode(get_option('msp_stamp_price_size_map','[]'), true));
		?>
		<div id="msp-invoice" data-product-id="<?php echo intval($product_id); ?>"
			data-product-base="<?php echo esc_attr($price_base); ?>"
			data-ink-map="<?php echo esc_attr(wp_json_encode($ink_map)); ?>"
			data-shape-map="<?php echo esc_attr(wp_json_encode($shape_map)); ?>"
			data-size-map="<?php echo esc_attr(wp_json_encode($size_map)); ?>"
			style="margin-top:16px;background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:16px;box-shadow:0 8px 24px rgba(0,0,0,.05)">
			<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;gap:10px;flex-wrap:wrap">
				<h3 style="margin:0">Devis en direct</h3>
				<div style="display:flex;gap:8px;flex-wrap:wrap">
					<a id="mspPayBtn" href="#" style="display:none;background:#10b981;color:#fff;border:none;border-radius:10px;padding:10px 12px;cursor:pointer;font-weight:600;text-decoration:none">Payer</a>
					<button id="mspGoArBtn" style="background:#2563eb;color:#fff;border:none;border-radius:10px;padding:10px 12px;cursor:pointer;font-weight:600">Suivant - AR</button>
				</div>
			</div>
			<table style="width:100%;border-collapse:collapse">
				<thead><tr><th style="text-align:left;padding:8px;border-bottom:1px solid #eee">Élément</th><th style="text-align:right;padding:8px;border-bottom:1px solid #eee">Prix</th></tr></thead>
				<tbody id="msp-invoice-items"></tbody>
				<tfoot><tr><td style="padding:8px;border-top:1px solid #eee;text-align:right;font-weight:700">Total</td><td id="msp-invoice-total" style="padding:8px;border-top:1px solid #eee;text-align:right;font-weight:700">0</td></tr></tfoot>
			</table>
			<p style="margin-top:8px;color:#6b7280;font-size:12px">Le total inclut le prix du produit + options sélectionnées (encre، forme، taille).</p>
		</div>
	</div>
	<script>
	(function(){
		const invoice = document.getElementById('msp-invoice');
		const itemsBody = document.getElementById('msp-invoice-items');
		const totalEl = document.getElementById('msp-invoice-total');
		const maps = {
			ink:  JSON.parse(invoice.dataset.inkMap || '{}'),
			shape:JSON.parse(invoice.dataset.shapeMap || '{}'),
			size: JSON.parse(invoice.dataset.sizeMap || '{}'),
		};
		const price = { base: parseFloat(invoice.dataset.productBase || '0') || 0 };
		let currentSelections = { ink_color:null, shape:null, size:null, preview_data_url:'', title:'Mon tampon' };

		function money(v){ try { return (new Intl.NumberFormat('fr-FR',{style:'currency',currency:'EUR'})).format(v); } catch(e){ return Number(v).toFixed(2); } }
		function p(map, key){ if(!key) return 0; key=String(key).toLowerCase(); return parseFloat(map[key] || 0) || 0; }
		function rebuildInvoice(){
			let rows=[], total=0;
			if (price.base>0){ rows.push(['Produit', price.base]); total+=price.base; }
			if (currentSelections.ink_color){ const v=p(maps.ink,currentSelections.ink_color); if (v>0){ rows.push(['Encre: '+currentSelections.ink_color, v]); total+=v; } }
			if (currentSelections.shape){ const v=p(maps.shape,currentSelections.shape); if (v>0){ rows.push(['Forme: '+currentSelections.shape, v]); total+=v; } }
			if (currentSelections.size){ const v=p(maps.size,currentSelections.size); if (v>0){ rows.push(['Taille: '+currentSelections.size, v]); total+=v; } }
			itemsBody.innerHTML = rows.map(r=>`<tr><td style="padding:8px;border-bottom:1px solid #f1f5f9">${r[0]}</td><td style="padding:8px;border-bottom:1px solid #f1f5f9;text-align:right">${money(r[1])}</td></tr>`).join('');
			totalEl.textContent = money(total);
		}
		window.addEventListener('message', function(ev){
			const msg = ev.data || {};
			if (msg.type==='stamp_customization_update' && msg.customization){
				const c=msg.customization;
				currentSelections.ink_color = c.inkColor || null;
				currentSelections.shape = c.shape || null;
				currentSelections.size = c.size || null;
				currentSelections.title = typeof c.title==='string' && c.title.trim()? c.title.trim() : currentSelections.title;
				rebuildInvoice();
			}
			if (msg.type==='msp_preview_updated' && msg.data && msg.data.preview_data_url){
				currentSelections.preview_data_url = msg.data.preview_data_url;
			}
		});
		document.getElementById('mspGoArBtn').addEventListener('click', function(){
  const ov = document.getElementById('mspSavingOverlay'); if (ov) { ov.style.display = 'flex'; }  // ← اینجا نمایش بده

  try{ sessionStorage.setItem('msp_stamp_product_id','<?php echo intval($product_id); ?>'); }catch(e){}
  try {
    sessionStorage.setItem('msp_stamp_size', currentSelections.size || '');
    sessionStorage.setItem('msp_stamp_shape', currentSelections.shape || '');
    sessionStorage.setItem('msp_stamp_ink', currentSelections.ink_color || '');
  } catch(e){}

  const iframe = document.getElementById('mspStampIframe');
  const doc = iframe && iframe.contentWindow && iframe.contentWindow.document;
  const node = doc && doc.getElementById('previewContent');
  const h2c = (iframe && iframe.contentWindow && iframe.contentWindow.html2canvas) || window.html2canvas;

  if (!node || !h2c) { if (ov) { ov.style.display='none'; } window.location.href = '<?php echo esc_url(msp_get_page_url_by_slug('ar-form')); ?>'; return; }

  h2c(node, { backgroundColor:'#fff', scale:2, useCORS:true, allowTaint:true })
  .then(canvas=>{
    try {
      sessionStorage.setItem('msp_stamp_preview', canvas.toDataURL('image/png'));
      sessionStorage.removeItem('msp_stamp_logo');
    } catch(e){}
    if (ov) { ov.style.display='none'; }  // ← قبل از ریدایرکت مخفی کن
    window.location.href = '<?php echo esc_url(msp_get_page_url_by_slug('ar-form')); ?>';
  })
  .catch(()=>{
    if (ov) { ov.style.display='none'; }  // ← در خطا هم مخفی کن
    window.location.href = '<?php echo esc_url(msp_get_page_url_by_slug('ar-form')); ?>';
  });
});
		rebuildInvoice();
	})();
	</script>
	<?php return ob_get_clean();
});

/* AR Form (10 targets) */
add_shortcode('msp_ar_form', function () {
	msp_redirect_to_login();
	$card_id = intval($_GET['card_id'] ?? 0);
	$stamp_preview = isset($_GET['stamp_preview']) ? esc_url_raw($_GET['stamp_preview']) : '';
	if ($card_id && get_post_type($card_id) !== 'ecard_digital_card') $card_id = 0;
	ob_start(); ?>
	<div style="max-width:1100px;margin:32px auto;background:#fff;border-radius:12px;box-shadow:0 10px 25px rgba(0,0,0,.1);padding:24px;position:relative;">
		<div style="display:flex;gap:16px;align-items:flex-start">
			<div style="flex:1;min-width:0">
				<h2 style="margin:0 0 12px;color:#111827;text-align:left;">Formulaire AR <?php echo $card_id? 'pour la carte #'.$card_id:''; ?></h2>
				<p style="margin:0 0 16px;color:#6b7280;">Jusqu'à 10 cibles. Pour chaque cible: 4 vidéos (DE, FR, EN, ES)، modèle 3D (.glb)، musique، lien Business et Google Form (optionnel).</p>

				<form id="mspAr10Form" method="post" enctype="multipart/form-data" style="display:grid;gap:16px;">
					<?php wp_nonce_field('msp_ar10_nonce', 'msp_ar10_nonce'); ?>
					<input type="hidden" name="card_id" value="<?php echo esc_attr($card_id); ?>">

                    <input type="hidden" name="stamp_preview" value="<?php echo esc_attr($stamp_preview); ?>">
<?php $stamp_logo = isset($_GET['stamp_logo']) ? esc_url_raw($_GET['stamp_logo']) : ''; ?>
<input type="hidden" name="stamp_logo" value="<?php echo esc_attr($stamp_logo); ?>">

<?php
$sku_dc = get_option('msp_sku_digital_card','digital-card');
$sku_st = get_option('msp_sku_stamp','stamp');
$sku_ar = get_option('msp_sku_ar_target','ar-target');

$dc_id = function_exists('wc_get_product_id_by_sku') ? (int) wc_get_product_id_by_sku($sku_dc) : 0;
$st_id = function_exists('wc_get_product_id_by_sku') ? (int) wc_get_product_id_by_sku($sku_st) : 0;
$ar_id = function_exists('wc_get_product_id_by_sku') ? (int) wc_get_product_id_by_sku($sku_ar) : 0;
?>
<script>
var MSP_ADD_TO_CART_NONCE = '<?php echo esc_js( wp_create_nonce("add_to_cart_nonce") ); ?>';
var MSP_GET_PRICE_NONCE   = '<?php echo esc_js( wp_create_nonce("get_price_nonce") ); ?>';
var MSP_PRODUCTS = {
  digitalCard: <?php echo $dc_id; ?>,
  stamp: <?php echo $st_id; ?>,
  arTarget: <?php echo $ar_id; ?>
};
</script>

<script>
	// تابع دریافت قیمت از ووکامرس
async function getProductPrice(productId, attributes) {
    try {
        const response = await fetch('/wp-admin/admin-ajax.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: new URLSearchParams({
                action: 'get_product_price',
                product_id: productId,
                attributes: JSON.stringify(attributes),
                nonce: '<?php echo wp_create_nonce("get_price_nonce"); ?>'
            })
        });
        
        const data = await response.json();
        return data.success ? data.data : null;
    } catch (error) {
        console.error('Error getting price:', error);
        return null;
    }
}

// استفاده در فرم
async function updateTotalPrice() {
    let totalPrice = 0;
    let cartItems = [];
    
    // کارت دیجیتال
    if (digitalCardData) {
        const priceData = await getProductPrice(123, {material: digitalCardData.material});
        if (priceData) {
            cartItems.push({
                product_id: 123,
                variation_id: priceData.variation_id,
                quantity: 1
            });
            totalPrice += parseFloat(priceData.price);
        }
    }
    
    // مهر
    if (stampData) {
        const priceData = await getProductPrice(124, {
            size: stampData.size,
            shape: stampData.shape,
            color: stampData.color
        });
        if (priceData) {
            cartItems.push({
                product_id: 124,
                variation_id: priceData.variation_id,
                quantity: 1
            });
            totalPrice += parseFloat(priceData.price);
        }
    }
    
    // نمایش قیمت کل
    document.getElementById('total-price').textContent = totalPrice.toFixed(2) + '€';
    
    return {cartItems, totalPrice};
}
// تابع محاسبه قیمت بر اساس انتخاب‌ها
function calculatePrice() {
    let totalPrice = 0;
    let cartItems = [];
    
    // محاسبه قیمت کارت دیجیتال
    if (digitalCardData) {
        const material = digitalCardData.material; // wood, metal, pvc
        const price = getDigitalCardPrice(material);
        
        cartItems.push({
            product_id: 123, // ID محصول Digital Card
            variation_id: getVariationId(123, {material: material}),
            quantity: 1
        });
        totalPrice += price;
    }
    
    // محاسبه قیمت مهر
    if (stampData) {
        const size = stampData.size; // small, medium, large, xl
        const shape = stampData.shape; // round, square, rectangle, custom
        const color = stampData.color; // red, blue, green, black
        
        cartItems.push({
            product_id: 124, // ID محصول Stamp
            variation_id: getVariationId(124, {size: size, shape: shape, color: color}),
            quantity: 1
        });
        totalPrice += getStampPrice(size, shape, color);
    }
    
    // محاسبه قیمت AR Target
    targets.forEach((target, index) => {
        if (target.image) {
            cartItems.push({
                product_id: 125, // ID محصول AR Target
                quantity: 1
            });
            totalPrice += 5; // قیمت ثابت AR Target
        }
    });
    
    return {cartItems, totalPrice};
}

// تابع دریافت variation_id از ووکامرس
function getVariationId(productId, attributes) {
    // این تابع باید از API ووکامرس variation_id رو بگیره
    // یا می‌تونی از یک lookup table استفاده کنی
    return variationLookup[productId][JSON.stringify(attributes)];
}
document.addEventListener('DOMContentLoaded', function () {
  var form = document.getElementById('mspAr10Form');
  var pv = sessionStorage.getItem('msp_stamp_preview') || '';
  var lg = sessionStorage.getItem('msp_stamp_logo') || '';
  if (pv) {
    var req = document.querySelector('input[name="targets[1][image]"]');
    if (req) req.required = false;

    var h1 = document.createElement('input');
    h1.type='hidden'; h1.name='stamp_preview'; h1.value=pv; form.appendChild(h1);
  }
  if (lg) {
    var h2 = document.createElement('input');
    h2.type='hidden'; h2.name='stamp_logo'; h2.value=lg; form.appendChild(h2);
  }
  // بعد از ساخت hidLg: مسیر برگشت به همین AR را ذخیره و به صفحه کارت دیجیتال برو
  var bizLink = document.getElementById('mspCreateBizCardLink');
if (bizLink) {
  bizLink.addEventListener('click', function(e){
    e.preventDefault();
    try { sessionStorage.setItem('msp_return_to_ar', window.location.href); } catch(e){}
    window.location.href = this.href;
  });
}
// اگر کارت دیجیتال ساخته شده، فیلد business_card_url تارگت 1 را پر کن
var bc = '';
try { bc = sessionStorage.getItem('msp_business_card_url') || ''; } catch(e){}
if (bc) {
  var bcInput = document.querySelector('input[name="targets[1][business_card_url]"]');
  if (bcInput && !bcInput.value) bcInput.value = bc;
  try { sessionStorage.removeItem('msp_business_card_url'); } catch(e){}
}
});
</script>


					<?php for ($i=1;$i<=10;$i++): $hidden = $i===1 ? '' : 'display:none;'; ?>
					<fieldset class="ar-target" data-index="<?php echo $i; ?>" style="border:1px solid #e5e7eb;border-radius:8px;padding:16px;<?php echo $hidden; ?>">
						<legend style="padding:0 8px;color:#374151;font-weight:700">Cible <?php echo $i; ?></legend>
						<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
							<div>
								<label style="display:block;margin-bottom:6px;font-weight:600;color:#374151;">Image cible <?php echo $i; ?> <?php echo $i===1 ? '(obligatoire)' : '(optionnel)'; ?></label>
								<input type="file" name="targets[<?php echo $i; ?>][image]" accept="image/*" <?php echo $i===1 ? 'required' : ''; ?> style="width:100%;padding:10px;border:1px solid #d1d5db;border-radius:8px;">
							</div>
							<div>
								<label style="display:block;margin-bottom:6px;font-weight:600;color:#374151;">Modèle 3D (.glb)</label>
								<input type="file" name="targets[<?php echo $i; ?>][model]" accept=".glb" style="width:100%;padding:10px;border:1px solid #d1d5db;border-radius:8px;">
							</div>
						</div>

						<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:10px">
							<div>
								<label style="display:block;margin-bottom:6px;font-weight:600;color:#374151;">Vidéo (Allemand)</label>
								<input type="file" name="targets[<?php echo $i; ?>][video_de]" accept="video/*" style="width:100%;padding:10px;border:1px solid #d1d5db;border-radius:8px;">
							</div>
							<div>
								<label style="display:block;margin-bottom:6px;font-weight:600;color:#374151;">Vidéo (Français)</label>
								<input type="file" name="targets[<?php echo $i; ?>][video_fr]" accept="video/*" style="width:100%;padding:10px;border:1px solid #d1d5db;border-radius:8px;">
							</div>
						</div>

						<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:10px">
							<div>
								<label style="display:block;margin-bottom:6px;font-weight:600;color:#374151;">Vidéo (Anglais)</label>
								<input type="file" name="targets[<?php echo $i; ?>][video_en]" accept="video/*" style="width:100%;padding:10px;border:1px solid #d1d5db;border-radius:8px;">
							</div>
							<div>
								<label style="display:block;margin-bottom:6px;font-weight:600;color:#374151;">Vidéo (Espagnol)</label>
								<input type="file" name="targets[<?php echo $i; ?>][video_es]" accept="video/*" style="width:100%;padding:10px;border:1px solid #d1d5db;border-radius:8px;">
							</div>
						</div>

						<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:10px">
							<div>
								<label style="display:block;margin-bottom:6px;font-weight:600;color:#374151;">Musique (optionnel)</label>
								<input type="file" name="targets[<?php echo $i; ?>][audio]" accept="audio/*" style="width:100%;padding:10px;border:1px solid #d1d5db;border-radius:8px;">
							</div>
							<div>
								<label style="display:block;margin-bottom:6px;font-weight:600;color:#374151;">Lien Google Form (optionnel)</label>
								<input type="url" name="targets[<?php echo $i; ?>][google_survey_url]" placeholder="https://forms.gle/..." style="width:100%;padding:10px;border:1px solid #d1d5db;border-radius:8px;">
							</div>
						</div>

						<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:10px">
							<div>
								<label style="display:block;margin-bottom:6px;font-weight:600;color:#374151;">Lien Carte Business (optionnel)</label>
								<input type="url" name="targets[<?php echo $i; ?>][business_card_url]" placeholder="https://..." style="width:100%;padding:10px;border:1px solid #d1d5db;border-radius:8px;">
								<?php if ($i===1): ?>
  <a id="mspCreateBizCardLink" href="<?php echo esc_url(msp_get_page_url_by_slug('digital-card')); ?>?from=ar" style="display:inline-block;margin-top:6px;text-decoration:none;padding:6px 10px;border:1px solid #e5e7eb;border-radius:6px;">Créer une carte business</a>
<?php endif; ?>
							</div>
						</div>
					</fieldset>
					<?php endfor; ?>

					<div style="display:flex;gap:10px;justify-content:center;">
						<button type="button" id="btnAddTarget" style="background:#111827;color:#fff;border:none;padding:10px 16px;border-radius:8px;cursor:pointer;">+ Ajouter une cible</button>
						<button type="submit" style="background:#16a34a;color:#fff;border:none;padding:10px 16px;border-radius:8px;cursor:pointer;">Valider</button>
					</div>
				</form>
			</div>

			<div style="width:320px;flex:0 0 320px;">
				<?php if ($stamp_preview): ?>
					<div style="position:sticky;top:10px;background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:10px">
						<div style="font-weight:700;margin-bottom:8px">Aperçu du tampon</div>
						<img src="<?php echo esc_url($stamp_preview); ?>" alt="" style="width:100%;height:auto;border-radius:10px;border:1px solid #e5e7eb">
					</div>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<script>
        document.addEventListener('DOMContentLoaded', function () {
  var form = document.getElementById('mspAr10Form');
  if (!form) return;

  // 1) خواندن از sessionStorage و افزودن به فرم به صورت hidden
  var pv = '';
  var lg = '';
  try {
    pv = sessionStorage.getItem('msp_stamp_preview') || '';
    lg = sessionStorage.getItem('msp_stamp_logo') || '';
  } catch (e) {}

  if (pv && !form.querySelector('input[name="stamp_preview"]')) {
    var hidPv = document.createElement('input');
    hidPv.type = 'hidden'; hidPv.name = 'stamp_preview'; hidPv.value = pv;
    form.appendChild(hidPv);
  }
  if (lg && !form.querySelector('input[name="stamp_logo"]')) {
    var hidLg = document.createElement('input');
    hidLg.type = 'hidden'; hidLg.name = 'stamp_logo'; hidLg.value = lg;
    form.appendChild(hidLg);
  }

  // اگر داده خودکار داریم، فیلد Target 1 اختیاری شود
  if (pv || lg) {
    var req = document.querySelector('input[name="targets[1][image]"]');
    if (req) req.required = false;
  }

  // 2) پیش‌نمایش کنار هر فیلد تصویر (تمام تارگت‌ها)
  var imageInputs = document.querySelectorAll('input[type="file"][name^="targets"][name$="[image]"]');
  imageInputs.forEach(function (inp) {
    // ساخت جعبه پیش‌نمایش کوچک کنار فیلد
    var previewWrap = document.createElement('div');
    previewWrap.style.marginTop = '6px';
    var img = document.createElement('img');
    img.style.maxWidth = '120px';
    img.style.height = 'auto';
    img.style.display = 'none';
    img.style.border = '1px solid #e5e7eb';
    img.style.borderRadius = '8px';
    previewWrap.appendChild(img);
    inp.parentNode.appendChild(previewWrap);

    // نمایش تصویر انتخابی کاربر
    inp.addEventListener('change', function (e) {
      var f = e.target.files && e.target.files[0];
      if (f) {
        img.src = URL.createObjectURL(f);
        img.style.display = 'block';
      } else {
        img.style.display = 'none';
      }
    });

    // اگر این Target 1 است، و pv/lg داریم، همان را نشان بده
    var nameAttr = inp.getAttribute('name') || '';
    if (nameAttr.indexOf('targets[1][image]') !== -1) {
      var auto = lg || pv;
      if (auto) {
        img.src = auto;
        img.style.display = 'block';
      }
    }
  });
});
	const sets = Array.from(document.querySelectorAll('.ar-target'));
	document.getElementById('btnAddTarget').addEventListener('click', ()=>{
		let hidden = null;
		for (let i=0;i<sets.length;i++){
			if (getComputedStyle(sets[i]).display==='none') { hidden = sets[i]; break; }
		}
		if (hidden) hidden.style.display = 'block';
		else alert('Maximum 10 cibles');
	});
	document.getElementById('mspAr10Form').addEventListener('submit', function(e){
		e.preventDefault();
		const fd = new FormData(this); fd.append('action','msp_create_ar_targets');
		fetch('<?php echo admin_url('admin-ajax.php'); ?>', { method:'POST', body:fd })
		.then(async (r)=>{
  const txt = await r.text();
  let d = null; try { d = JSON.parse(txt); } catch(e){}
  if (!d) { throw new Error('Réponse invalide'); }
  if (!d.success) {
    const html  = d.html || (d.data && d.data.html);
    const title = d.title || (d.data && d.data.title) || 'Erreur';
    const host = document.getElementById('mspAr10Form');
    if (host && html) {
      const wrap = document.createElement('div');
      wrap.innerHTML = html;
      host.parentNode.insertBefore(wrap, host);
      window.scrollTo({ top: wrap.offsetTop - 20, behavior: 'smooth' });
      return Promise.reject('shown');
    }
    return Promise.reject(title);
  }
  return d;
})
		.then(async d=>{
  const cartItems = [];

  // 1) اگر Target 1 لینک کارت دیجیتال دارد → یک کارت دیجیتال
  const bcInput = document.querySelector('input[name="targets[1][business_card_url]"]');
  const hasDigital = !!(bcInput && bcInput.value.trim());
  if (hasDigital && MSP_PRODUCTS.digitalCard) {
    // اگر کارت دیجیتال وارییشن دارد (material)، variation_id را از ووکامرس بگیر:
    // const material = digitalCardData?.material; // اگر داری
    // const dcVar = material ? await getProductPrice(MSP_PRODUCTS.digitalCard, { material }) : null;
    // if (dcVar?.variation_id) cartItems.push({ product_id: MSP_PRODUCTS.digitalCard, quantity: 1, variation_id: dcVar.variation_id });
    // else
    cartItems.push({ product_id: MSP_PRODUCTS.digitalCard, quantity: 1 });
  }

  // 2) اگر از کاستومایزر مهر لوگو/پیش‌نمایش داریم → یک مهر
  let hasStamp = false;
  try { hasStamp = !!(sessionStorage.getItem('msp_stamp_logo') || sessionStorage.getItem('msp_stamp_preview')); } catch(e){}
  // 3) تعداد تارگت‌های دارای تصویر → یک محصول AR Target با quantity
  if (MSP_PRODUCTS.arTarget) {
    const imageInputs = document.querySelectorAll('input[type="file"][name^="targets"][name$="[image]"]');
    let count = 0;
    imageInputs.forEach(inp => { if (inp.files && inp.files.length) count++; });
    // اگر Target 1 اتوماتیک با لوگو/پیش‌نمایش پر شده بود و فایل آپلود نشده بود، آن را هم جزء count حساب کن:
    let autoT1 = false;
    try { autoT1 = !!(sessionStorage.getItem('msp_stamp_logo') || sessionStorage.getItem('msp_stamp_preview')); } catch(e){}
    const t1Uploaded = document.querySelector('input[name="targets[1][image]"]')?.files?.length > 0;
    if (autoT1 && !t1Uploaded) count++;

    if (count > 0) cartItems.push({ product_id: MSP_PRODUCTS.arTarget, quantity: count });
  }

  // محاسبه تعداد تارگت‌هایی که تصویر دارند
let count = 0;
document.querySelectorAll('input[type="file"][name^="targets"][name$="[image]"]').forEach(inp => {
  if (inp.files && inp.files.length) count++;
});
let autoT1 = false;
try { autoT1 = !!(sessionStorage.getItem('msp_stamp_logo') || sessionStorage.getItem('msp_stamp_preview')); } catch(e){}
const t1Uploaded = document.querySelector('input[name="targets[1][image]"]')?.files?.length > 0;
if (autoT1 && !t1Uploaded) count++;

// آیا کارت دیجیتال انتخاب شده؟ (وجود لینک در تارگت 1)
const dc_selected = !!(document.querySelector('input[name="targets[1][business_card_url]"]')?.value.trim());

// اگر جنسی برای کارت دیجیتال داری، اینجا پر کن (bois|metal|pvc). اگر نداری خالی بگذار:
const dc_material = (window.digitalCardData && window.digitalCardData.material) ? String(window.digitalCardData.material) : '';



// ارسال همراه با آیتم‌های سبد
// قبل از ساخت fetch اضافه کن
let st_size = '', st_shape = '', st_ink = '';
try {
  st_size = sessionStorage.getItem('msp_stamp_size') || '';
  st_shape = sessionStorage.getItem('msp_stamp_shape') || '';
  st_ink = sessionStorage.getItem('msp_stamp_ink') || '';
} catch(e){}

let st_prod = '';
try { st_prod = sessionStorage.getItem('msp_stamp_product_id') || ''; } catch(e){}


const fd = new FormData();
fd.append('action','add_to_woocommerce_cart');
fd.append('items', JSON.stringify(cartItems));
fd.append('nonce', MSP_ADD_TO_CART_NONCE);
fd.append('ar_targets_count', String(count));
fd.append('dc_selected', dc_selected ? '1' : '0');
fd.append('dc_material', dc_material);
fd.append('stamp_size', st_size);
fd.append('stamp_shape', st_shape);
fd.append('stamp_ink', st_ink);
fd.append('stamp_product_id', st_prod);
try { fd.append('stamp_preview', sessionStorage.getItem('msp_stamp_preview') || ''); } catch(e){}
try { fd.append('physical_card', sessionStorage.getItem('msp_physical_card') || ''); } catch(e){}
try { fd.append('digital_card_url', sessionStorage.getItem('msp_business_card_url') || ''); } catch(e){}
try {
  if (!sessionStorage.getItem('msp_physical_card')) sessionStorage.removeItem('msp_physical_card');
  sessionStorage.removeItem('msp_stamp_logo'); // دیگر از این استفاده نمی‌کنیم
} catch(e){}

const res = await fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
  method: 'POST',
  body: fd,
  credentials: 'same-origin'
}).then(r=>r.json());

if (!res || !res.success) {
  alert('error , add to cart failed ! ');
  window.location.href = '/cart';
  return;
}
window.location.href = '/cart';
return;
})
.catch(err=>{
  if (err === 'shown') return;
  alert('Erreur AR: ' + (err && err.message ? err.message : err));
});
	});
	</script>
	<?php return ob_get_clean();
});
add_action('wp_ajax_msp_create_ar_targets', 'msp_create_ar_targets_handler');
function msp_create_ar_targets_handler(){
	if (!wp_verify_nonce($_POST['msp_ar10_nonce'] ?? '', 'msp_ar10_nonce')) wp_send_json_error('Erreur de sécurité');
	if (!msp_is_user_logged_in()) wp_send_json_error('Utilisateur non connecté');
	$card_id = intval($_POST['card_id'] ?? 0);
	if ($card_id && get_post_type($card_id) !== 'ecard_digital_card') $card_id = 0;
	$user_id = get_current_user_id();
	$ar_id = wp_insert_post([ 'post_title'=>'Expérience AR', 'post_content'=>'', 'post_status'=>'publish', 'post_type'=>'msp_ar_experience', 'post_author'=>$user_id ]);
    // Helper to persist data URL image to uploads and return URL
$save_data_url_image = function(string $dataUrl, string $filename = 'stamp-image.png'){
    if (!preg_match('/^data:image\\/(png|jpe?g);base64,(.+)$/i', $dataUrl, $m)) return '';
    $type = strtolower($m[1]);
    $base64 = $m[2];
    $bin = base64_decode($base64);
    if ($bin === false) return '';
    $upload = wp_upload_dir();
    $ext = ($type === 'jpeg' || $type === 'jpg') ? 'jpg' : 'png';
    $filename = sanitize_file_name(pathinfo($filename, PATHINFO_FILENAME)) . '.' . $ext;
    $filepath = trailingslashit($upload['path']) . wp_unique_filename($upload['path'], $filename);
    if (!file_put_contents($filepath, $bin)) return '';
    $attachment = [
        'post_mime_type' => ('image/' . $ext),
        'post_title'     => sanitize_file_name($filename),
        'post_content'   => '',
        'post_status'    => 'inherit'
    ];
    $attach_id = wp_insert_attachment($attachment, $filepath);
    if (is_wp_error($attach_id) || !$attach_id) return '';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $attach_data = wp_generate_attachment_metadata($attach_id, $filepath);
    wp_update_attachment_metadata($attach_id, $attach_data);
    $url = wp_get_attachment_url($attach_id);
    return $url ?: '';
};

$stamp_preview_in = isset($_POST['stamp_preview']) ? trim((string) $_POST['stamp_preview']) : '';
$stamp_logo_in    = isset($_POST['stamp_logo']) ? trim((string) $_POST['stamp_logo']) : '';

$autoTarget1Url = '';
if ($stamp_logo_in) {
    $autoTarget1Url = (stripos($stamp_logo_in, 'data:image') === 0) ? $save_data_url_image($stamp_logo_in, 'target-1-logo.png') : esc_url_raw($stamp_logo_in);
} elseif ($stamp_preview_in) {
    $autoTarget1Url = (stripos($stamp_preview_in, 'data:image') === 0) ? $save_data_url_image($stamp_preview_in, 'target-1-preview.png') : esc_url_raw($stamp_preview_in);
}
	if (is_wp_error($ar_id)) wp_send_json_error('Erreur lors de la création AR');

	$targets = [];

// پردازش آپلودهای معمول کاربر
if (!empty($_FILES['targets']['name']) && is_array($_FILES['targets']['name'])) {
	for ($i=1;$i<=10;$i++){
		$slot = ['image'=>'','video_de'=>'','video_fr'=>'','video_en'=>'','video_es'=>'','model'=>'','audio'=>'','business_card_url'=>'','google_survey_url'=>''];
		$slot['business_card_url'] = isset($_POST['targets'][$i]['business_card_url']) ? esc_url_raw($_POST['targets'][$i]['business_card_url']) : '';
		$slot['google_survey_url'] = isset($_POST['targets'][$i]['google_survey_url']) ? esc_url_raw($_POST['targets'][$i]['google_survey_url']) : '';

		foreach (['image','video_de','video_fr','video_en','video_es','model','audio'] as $key) {
			if (!empty($_FILES['targets']['name'][$i][$key])) {
				$file = [
					'name'     => $_FILES['targets']['name'][$i][$key],
					'type'     => $_FILES['targets']['type'][$i][$key],
					'tmp_name' => $_FILES['targets']['tmp_name'][$i][$key],
					'error'    => $_FILES['targets']['error'][$i][$key],
					'size'     => $_FILES['targets']['size'][$i][$key],
				];
				$up = wp_handle_upload($file, ['test_form'=>false]);
				if (!isset($up['error'])) {
					if ($key==='model') $slot['model'] = $up['url'];
					elseif ($key==='audio') $slot['audio'] = $up['url'];
					else $slot[$key] = $up['url'];
				}
			}
		}

		// اگر Target 1 تصویر ندارد، با autoTarget1Url پرش کن
		if ($i === 1 && empty($slot['image']) && $autoTarget1Url) {
			$slot['image'] = $autoTarget1Url;
		}

		if (!empty($slot['image']) || !empty($slot['business_card_url']) || !empty($slot['google_survey_url'])) {
			$targets[$i] = $slot;
		}
	}
} else {
	// اگر هیچ فایلی ارسال نشد ولی پیش‌نمایش/لوگو داریم، حداقل Target 1 را بساز
	if ($autoTarget1Url) {
		$targets[1] = [
			'image' => $autoTarget1Url,
			'video_de'=>'','video_fr'=>'','video_en'=>'','video_es'=>'',
			'model'=>'','audio'=>'',
			'business_card_url'=>'','google_survey_url'=>''
		];
	}
}	
	if ($card_id) update_post_meta($ar_id, 'ar_card_id', $card_id);
	update_post_meta($ar_id, 'ar_targets', wp_json_encode($targets));
	update_post_meta($ar_id, 'ar_user_id', $user_id);
	$redirect = $card_id ? (msp_get_page_url_by_slug('card-preview') . '?card_id=' . $card_id) : msp_get_page_url_by_slug('dashboard');
	wp_send_json_success(['redirect_url'=>$redirect]);
}

function msp_get_product_price() {
	if (empty($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'],'get_price_nonce')) {
		wp_send_json_error('Invalid nonce', 400);
	}
	$product_id = intval($_POST['product_id'] ?? 0);
	$attributes = json_decode(stripslashes($_POST['attributes'] ?? '[]'), true);
	$product = wc_get_product($product_id);
	if ($product && $product->is_type('variable')) {
		$variation_id = $product->get_matching_variation($attributes);
		if ($variation_id) {
			$variation = wc_get_product($variation_id);
			wp_send_json_success([
				'variation_id' => $variation_id,
				'price' => $variation->get_price()
			]);
		}
	}
	wp_send_json_error('Variation not found');
}

/* Card Preview */
add_shortcode('msp_card_preview', function(){
	msp_redirect_to_login();
	$card_id = intval($_GET['card_id'] ?? 0);
	if (!$card_id || get_post_type($card_id) !== 'ecard_digital_card') {
		return '<div style="max-width:800px;margin:24px auto;background:#fff;border-radius:12px;padding:24px;">Carte invalide.</div>';
	}
	$design = get_post_meta($card_id,'dc_design_json',true);
	$name   = get_post_meta($card_id,'dc_name',true);
	$title  = get_post_meta($card_id,'dc_title',true);
	$phone  = get_post_meta($card_id,'dc_phone',true);
	$email  = get_post_meta($card_id,'dc_email',true);
	$addr   = get_post_meta($card_id,'dc_address',true);
	$site   = get_post_meta($card_id,'dc_website',true);
	$linkedin = get_post_meta($card_id,'dc_linkedin',true);
	$personal = get_post_meta($card_id,'dc_personal_photo',true);
	$companyLogo = get_post_meta($card_id,'dc_company_logo',true);
	
	// Parse design data
	$designData = json_decode($design, true);
	$theme = $designData['theme'] ?? 'flag';
	$orient = $designData['orient'] ?? 'v';
	
	ob_start(); ?>
	<style>
	/* ====== THEME 1: DRAPEAU FR ====== */
	.theme-flag{background:#0f214a;color:#fff;border:1px solid #0d1b3a}
	.theme-flag .flagbar{height:72px;display:flex}
	.theme-flag .fr-b{flex:1;background:#002395}
	.theme-flag .fr-w{flex:1;background:#fff}
	.theme-flag .fr-r{flex:1;background:#ED2939}
	.theme-flag .avatar-ring{width:104px;height:104px;border-radius:50%;
	  border:6px solid #fff;box-shadow:0 0 0 4px #ED2939,0 0 0 8px #002395;
	  background:#fff;overflow:hidden;position:absolute;left:50%;transform:translateX(-50%);top:38px}
	.theme-flag .thumb img{width:100%;height:100%;object-fit:cover}
	.theme-flag .hts-btns a{background:linear-gradient(180deg,rgba(255,255,255,.06),rgba(255,255,255,.02))}
	.theme-flag .meta{font-weight:600}

	/* ====== THEME 2: LUXE NAVY/OR ====== */
	.theme-luxe{background:#0a1020;color:#F5F5F5;border:1px solid rgba(255,215,0,.28)}
	.theme-luxe:before{content:"";position:absolute;inset:0;border-radius:22px;box-shadow:inset 0 0 0 2px rgba(255,215,0,.38);pointer-events:none}
	.theme-luxe .avatar-gold{width:120px;height:120px;border-radius:50%;border:5px solid #ffd700;
	  box-shadow:0 0 0 3px rgba(255,215,0,.35),0 10px 25px rgba(0,0,0,.25);overflow:hidden;margin:6px auto 12px;background:#fff}
	.theme-luxe .gold-line{height:1px;background:linear-gradient(90deg,#b38b00,#ffd700,#b38b00);opacity:.9;margin:8px 0 12px}
	.theme-luxe .hts-btns a{border-color:rgba(255,215,0,.35);background:linear-gradient(180deg,rgba(255,215,0,.10),rgba(8,8,8,.0));color:#fff}

	/* ====== THEME 3: BLEU MINIMAL + PLAYER ====== */
	.theme-min{background:#183788;color:#fff;border:1px solid #142f74}
	.theme-min .player{border:2px solid #fff;border-radius:16px;padding:16px;margin-top:12px;background:rgba(255,255,255,.06)}
	.theme-min .playbtn{width:66px;height:66px;border-radius:50%;border:3px solid #fff;display:flex;justify-content:center;align-items:center;margin:0 auto 10px}
	.theme-min .playbtn:after{content:"";border-left:18px solid #fff;border-top:12px solid transparent;border-bottom:12px solid transparent;margin-left:6px}
	.theme-min .progress{height:6px;border-radius:6px;background:#fff;opacity:.5;margin-top:8px}
	.theme-min .progress .dot{width:14px;height:14px;border-radius:50%;background:#ff3344;position:relative;top:-4px;left:35%}
	.theme-min .hts-btns a{background:linear-gradient(180deg,rgba(255,255,255,.08),rgba(255,255,255,.02))}

	/* کلاس‌های پایه */
	.hts-card{margin:18px auto;border:1px solid #E6E6E6;border-radius:22px;padding:16px;max-width:440px;position:relative;overflow:hidden;box-shadow:0 6px 18px rgba(0,0,0,.06)}
	.hts-card h2{margin:6px 0 4px;font-weight:800;letter-spacing:.2px}
	.hts-card .meta{opacity:.9;margin-bottom:12px}
	.hts-btns a{display:block;margin:8px 0;padding:12px 14px;border:1px solid rgba(255,255,255,.28);border-radius:12px;text-align:center;text-decoration:none;transition:.2s}
	.hts-btns a:hover{transform:translateY(-1px)}
	
	/* ====== Social row ====== */
	.icon-row{display:flex;gap:14px;margin-top:10px;align-items:center}
	.icon-row a{text-decoration:none;opacity:.95}
	.social-tag{font-size:12px;opacity:.85}
	</style>
	
	<div style="max-width:1100px;margin:24px auto;background:#fff;border-radius:12px;box-shadow:0 10px 25px rgba(0,0,0,.08);padding:16px;position:relative;">
		<a href="<?php echo esc_url(msp_get_page_url_by_slug('dashboard')); ?>" style="position:absolute;right:16px;top:16px;background:#111827;color:#fff;border-radius:8px;padding:8px 12px;text-decoration:none;">Tableau de bord</a>

		<h2 style="margin:0 0 10px;">Aperçu de la carte (depuis votre design)</h2>
		<p style="margin:0 0 12px;color:#6b7280">Cet aperçu ne modifie pas le thème public.</p>

		<div id="cardCanvas" class="hts-card <?php echo $orient==='h'?'hts-horiz':''; ?> theme-<?php echo esc_attr($theme); ?>" style="width:100%;max-width:520px;aspect-ratio:1.586;border:1px dashed #e5e7eb;border-radius:12px;position:relative;padding:0;background:#f9fafb;overflow:hidden;margin:0 auto;">
			<div id="cardInner" class="c-content theme-<?php echo esc_attr($theme); ?>" style="position:relative;width:100%;height:100%;border-radius:12px;overflow:hidden;">
				<?php if ($theme === 'flag'): ?>
					<div class="flagbar" style="height:72px;display:flex;">
						<div class="fr-b" style="flex:1;background:#002395;"></div>
						<div class="fr-w" style="flex:1;background:#fff;"></div>
						<div class="fr-r" style="flex:1;background:#ED2939;"></div>
					</div>
					<div class="avatar-ring" style="width:104px;height:104px;border-radius:50%;border:6px solid #fff;box-shadow:0 0 0 4px #ED2939,0 0 0 8px #002395;background:#fff;overflow:hidden;position:absolute;left:50%;transform:translateX(-50%);top:38px;">
						<?php if ($personal): ?>
							<img src="<?php echo esc_url($personal); ?>" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:50%;">
						<?php endif; ?>
					</div>
					<div style="height:60px;"></div>
				<?php elseif ($theme === 'luxe'): ?>
					<div class="avatar-gold" style="width:120px;height:120px;border-radius:50%;border:5px solid #ffd700;box-shadow:0 0 0 3px rgba(255,215,0,.35),0 10px 25px rgba(0,0,0,.25);overflow:hidden;margin:6px auto 12px;background:#fff;">
						<?php if ($personal): ?>
							<img src="<?php echo esc_url($personal); ?>" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:50%;">
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<div class="body" style="padding:14px;">
					<h2 style="margin:6px 0 4px;font-weight:800;letter-spacing:.2px;color:inherit;"><?php echo esc_html($name ?: ''); ?></h2>
					<div class="meta" style="opacity:.9;margin-bottom:12px;color:inherit;"><?php echo esc_html($title); ?></div>
					
					<?php if ($theme === 'luxe'): ?>
						<div class="gold-line" style="height:1px;background:linear-gradient(90deg,#b38b00,#ffd700,#b38b00);opacity:.9;margin:8px 0 12px;"></div>
					<?php endif; ?>

					<div class="hts-btns">
						<?php if ($phone): ?>
							<a href="tel:<?php echo esc_attr($phone); ?>" style="display:block;margin:8px 0;padding:12px 14px;border:1px solid rgba(255,255,255,.28);border-radius:12px;text-align:center;text-decoration:none;transition:.2s;color:inherit;">📞 Appeler</a>
						<?php endif; ?>
						<?php if ($email): ?>
							<a href="mailto:<?php echo esc_attr($email); ?>" style="display:block;margin:8px 0;padding:12px 14px;border:1px solid rgba(255,255,255,.28);border-radius:12px;text-align:center;text-decoration:none;transition:.2s;color:inherit;">✉️ E-mail</a>
						<?php endif; ?>
						<?php if ($site): ?>
							<a href="<?php echo esc_url($site); ?>" target="_blank" style="display:block;margin:8px 0;padding:12px 14px;border:1px solid rgba(255,255,255,.28);border-radius:12px;text-align:center;text-decoration:none;transition:.2s;color:inherit;">🌐 Site web</a>
						<?php endif; ?>
					</div>

					<div class="icon-row" style="display:flex;gap:14px;margin-top:10px;align-items:center;">
						<?php if ($linkedin): ?>
							<a href="<?php echo esc_url($linkedin); ?>" target="_blank" style="text-decoration:none;opacity:.95;">in <span class="social-tag" style="font-size:12px;opacity:.85;">LinkedIn</span></a>
						<?php endif; ?>
					</div>

					<?php if ($theme === 'min'): ?>
						<div class="player" style="border:2px solid #fff;border-radius:16px;padding:16px;margin-top:12px;background:rgba(255,255,255,.06);">
							<div class="playbtn" style="width:66px;height:66px;border-radius:50%;border:3px solid #fff;display:flex;justify-content:center;align-items:center;margin:0 auto 10px;"></div>
							<div class="progress" style="height:6px;border-radius:6px;background:#fff;opacity:.5;margin-top:8px;">
								<div class="dot" style="width:14px;height:14px;border-radius:50%;background:#ff3344;position:relative;top:-4px;left:35%;"></div>
							</div>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>
	<script>
	(function(){
		const design = (function(){ try { return JSON.parse(<?php echo json_encode($design ? $design : 'null'); ?>); } catch(e){ return null; } })();
		function renderDesign(){
			const inner = document.getElementById('cardInner');
			if(!inner) return;
			
			// Apply theme-specific styles
			const theme = '<?php echo esc_js($theme); ?>';
			const orient = '<?php echo esc_js($orient); ?>';
			
			// Update theme classes
			inner.className = 'c-content theme-' + theme;
			if (orient === 'h') {
				inner.parentElement.classList.add('hts-horiz');
			}
			
			// Apply theme-specific background colors
			if (theme === 'flag') {
				inner.style.background = '#0f214a';
				inner.style.color = '#fff';
			} else if (theme === 'luxe') {
				inner.style.background = '#0a1020';
				inner.style.color = '#F5F5F5';
			} else if (theme === 'min') {
				inner.style.background = '#183788';
				inner.style.color = '#fff';
			}
			
			// Render design elements if available
			if (design && Array.isArray(design.textLines)){
				design.textLines.forEach((txt, idx)=>{
					const el = document.createElement('div');
					el.textContent = (txt||'').trim() || ' ';
					el.style.position='absolute'; 
					el.style.left='14px'; 
					el.style.top=(10+idx*28)+'px';
					el.style.font='600 18px system-ui';
					el.style.color = inner.style.color || '#fff';
					inner.appendChild(el);
				});
			}
			
			if (design && design.logo){
				const logo = document.createElement('div');
				logo.style.position='absolute'; 
				logo.style.left='40px'; 
				logo.style.top='40px'; 
				logo.style.width='84px'; 
				logo.style.height='84px';
				logo.style.backgroundImage = `url(${design.logo})`; 
				logo.style.backgroundSize='contain'; 
				logo.style.backgroundRepeat='no-repeat'; 
				logo.style.backgroundPosition='center';
				inner.appendChild(logo);
			}
		}
		renderDesign();
	})();
	</script>
	<?php return ob_get_clean();
});

/* Public Card View - FULLSCREEN */
add_action('template_redirect', function(){
	if (is_page() && get_queried_object() && get_queried_object()->post_name === 'digital-card' && isset($_GET['view'])) {
		$cid = intval($_GET['view']);
		wp_redirect(msp_get_page_url_by_slug('card-view').'?card_id='.$cid);
		exit;
	}
	if (is_page() && get_queried_object() && get_queried_object()->post_name === 'card-view') {
		msp_render_full_card_view();
		exit;
	}
});
add_action('wp_ajax_msp_set_theme', function () {
	if (!is_user_logged_in()) wp_send_json_error(['message'=>'Non autorisé'], 403);
	$card_id = isset($_POST['card_id']) ? intval($_POST['card_id']) : 0;
	$theme = isset($_POST['theme']) ? sanitize_text_field($_POST['theme']) : '';
	$nonce = isset($_POST['security']) ? $_POST['security'] : '';
	if (!$card_id || !wp_verify_nonce($nonce, 'msp_set_theme_'.$card_id)) wp_send_json_error(['message'=>'Requête invalide'], 400);
	$author_id = intval(get_post_field('post_author', $card_id));
	if ($author_id !== get_current_user_id()) wp_send_json_error(['message'=>'Accès refusé'], 403);
	$themes = msp_valid_themes();
	if (!isset($themes[$theme])) wp_send_json_error(['message'=>'Thème invalide'], 400);
	update_post_meta($card_id, 'msp_theme', $theme);
	wp_send_json_success(['ok'=>true]);
});

function msp_render_full_card_view() {
	$card_id = intval($_GET['card_id'] ?? 0);
	$card = get_post($card_id);
	if (!$card || $card->post_type !== 'ecard_digital_card') {
		status_header(404);
		echo '<!doctype html><html lang="fa"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>no digital card</title></head><body style="margin:0;font-family:system-ui,Segoe UI,Arial"><div style="display:flex;align-items:center;justify-content:center;height:100vh;">No Digital Card</div></body></html>';
		return;
	}
	$owner_id = (int) $card->post_author;
	$name   = get_post_meta($card_id,'dc_name',true);
	$title  = get_post_meta($card_id,'dc_title',true);
	$phone  = get_post_meta($card_id,'dc_phone',true);
	$email  = get_post_meta($card_id,'dc_email',true);
	$addr   = get_post_meta($card_id,'dc_address',true);
	$site   = get_post_meta($card_id,'dc_website',true);
	$linkedin   = get_post_meta($card_id,'dc_linkedin',true);
	$personal   = get_post_meta($card_id,'dc_personal_photo',true);
	$companyLogo= get_post_meta($card_id,'dc_company_logo',true);
	$instagram  = get_post_meta($card_id,'dc_instagram',true);
	$telegram   = get_post_meta($card_id,'dc_telegram',true);
	$whatsapp   = get_post_meta($card_id,'dc_whatsapp',true);
	$github     = get_post_meta($card_id,'dc_github',true);
	$facebook   = get_post_meta($card_id,'dc_facebook',true);
	$other      = get_post_meta($card_id,'dc_other',true);

	$stored_theme = get_post_meta($card_id, 'msp_theme', true);
	$allowed_themes = [
		'luxe' => 'Luxe Navy/Gold',
		'white' => 'Classic White',
		'black' => 'Elegant Black',
		'brown' => 'Brown Pro'
	];
	$theme = $stored_theme && isset($allowed_themes[$stored_theme]) ? $stored_theme : 'luxe';
	$is_owner = is_user_logged_in() && (int)get_current_user_id()===$owner_id;
	$nonce = wp_create_nonce('msp_set_theme_'.$card_id);

	$assets_url = plugins_url('assets/', __FILE__);
	$icons = [
		'phone'     => $assets_url . 'phone.svg',
		'website'   => $assets_url . 'website.svg',
		'email'     => $assets_url . 'email.svg',
		'instagram' => $assets_url . 'instagram.svg',
		'telegram'  => $assets_url . 'telegram.svg',
		'whatsapp'  => $assets_url . 'whatsapp.svg',
		'linkedin'  => $assets_url . 'linkedin.svg',
		'github'    => $assets_url . 'github.svg',
		'facebook'  => $assets_url . 'facebook.svg',
		'other'     => $assets_url . 'website.svg',
	];

	$socials = [
		'instagram' => $instagram,
		'telegram'  => $telegram,
		'whatsapp'  => $whatsapp,
		'linkedin'  => $linkedin,
		'github'    => $github,
		'facebook'  => $facebook,
		'other'     => $other
	];

	$themeStyles = [
		'luxe'   => [ 'icon' => "#FFD600", 'bg' => "#fff",     'border' => "#FFD600" ],
		'white'  => [ 'icon' => "#2563eb", 'bg' => "#e5e7eb",  'border' => "#2563eb" ],
		'black'  => [ 'icon' => "#fff",    'bg' => "#222",     'border' => "#fff" ],
		'brown'  => [ 'icon' => "#c49a6c", 'bg' => "#fff",     'border' => "#c49a6c" ]
	];
	$style = isset($themeStyles[$theme]) ? $themeStyles[$theme] : $themeStyles['luxe'];

	$vcard_link = add_query_arg([
		'action' => 'msp_download_vcard',
		'card_id' => $card_id,
		'nonce' => wp_create_nonce('msp_download_vcard')
	], admin_url('admin-ajax.php'));

	?>
	<!doctype html>
	<html lang="fa">
	<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
	<title><?php echo esc_html($name ?: 'Digital card'); ?></title>
	<style>
	body { background: #F8FAFC; margin:0; font-family:system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial }
	.dc-view-main { display:flex; align-items:center; justify-content:center; min-height:100vh; }
	.dc-card-preview { width:100%; max-width:600px; aspect-ratio:0.7; border:1px dashed #cbd5e1; border-radius:18px; background:#fff; overflow:hidden; position:relative; margin:0 auto; }
	.theme-luxe   { background:#0c1c3d; color:#f5d37c; }
	.theme-white  { background:#fff;    color:#2563eb; }
	.theme-black  { background:#18191a; color:#fff; }
	.theme-brown  { background:#7c6653; color:#fff; }
	.dc-logo-img { width:100%; max-height:260px; object-fit:cover; border-radius:18px 18px 0 0; }
	.dc-profile-img { position:absolute; top:25px; right:24px; width:150px; height:150px; border-radius:50%; border:4px solid #f5d37c; object-fit:cover; background:#fff; }
	.theme-white .dc-profile-img { top:175px; left:60px; width:124px; height:124px; border:3px solid #e5e7eb; }
	.theme-black .dc-profile-img { top:220px; left:50%; transform:translateX(-50%); width:140px; height:140px; border:6px solid #fff; }
	.theme-brown .dc-profile-img { top:178px; left:50%; transform:translateX(-50%); width:109px; height:109px; border-radius:18px; border:4px solid #fff; }
	.dc-name { font-size:26px; font-weight:800; margin:106px 0 0 22px; }
	.dc-title { font-size:18px; font-style:italic; margin:0 0 0 22px; }
	.dc-address { font-size:18px; margin:0 0 0 22px; }
	.theme-white .dc-name { margin-top:122px; text-align:center; color:#1c314d; }
	.theme-white .dc-title { text-align:center; color:#374151; font-style:normal; }
	.theme-white .dc-address { text-align:center; }
	.theme-black .dc-name, .theme-black .dc-title, .theme-black .dc-address { position:absolute; left:36px; z-index:4; text-shadow:0 2px 12px rgba(0,0,0,0.24); }
	.theme-black .dc-name { top:140px; font-size:26px; font-weight:bold; }
	.theme-black .dc-title { top:185px; font-size:22px; }
	.theme-black .dc-address { top:215px; font-size:22px; }
	.theme-brown .dc-name { margin-top:50px; text-align:center; font-size:30px; font-weight:900; color:#fff; }
	.theme-brown .dc-title, .theme-brown .dc-address { text-align:center; font-size:26px; color:#fff; }

	.dc-info-box { margin:2px 22px 0 22px; background:#fff; color:#222; padding:12px 16px; border-radius:12px; }
	.theme-white .dc-info-box { margin-top:4px; text-align:center; background:#f8fafc; color:#1c314d; padding:14px 16px; }
	.theme-black .dc-info-box { margin-top:300px !important; text-align:center; background:#222; color:#fff; padding:18px 18px; }
	.theme-brown .dc-info-box { margin-top:4px; text-align:center; background:#fff; color:#7c6653; padding:15px 17px; border-radius:18px; }

	.dc-socials-row { margin:8px 22px 0 22px; display:flex; gap:8px; flex-wrap:wrap; }
	.theme-white .dc-socials-row { margin:8px 0 0 0; display:grid; grid-template-columns:repeat(3,1fr); gap:8px 6px; justify-items:center; }
	.theme-black .dc-socials-row { margin:12px 0 0 0; display:flex; gap:8px; flex-wrap:wrap; justify-content:center; }
	.theme-brown .dc-socials-row { margin:12px 0 0 0; display:flex; gap:8px; flex-wrap:wrap; justify-content:center; }

	.dc-social-icon { width:38px; height:38px; border-radius:50%; display:flex; align-items:center; justify-content:center; box-sizing:border-box; cursor:pointer; transition:background .2s,box-shadow .2s }
	.dc-social-icon object { width:24px; height:24px; color:inherit; filter: drop-shadow(0 0 0 <?php echo $style['icon']; ?>); opacity:1;transition:filter .2s,opacity .2s;}
	.dc-social-icon:hover object, .dc-social-icon:focus object { filter: drop-shadow(0 0 6px <?php echo $style['icon']; ?>); opacity:1; }
	.dc-social-icon:active object { filter: brightness(1.3) drop-shadow(0 0 8px <?php echo $style['icon']; ?>); }
	.dc-vcard-btn-luxe { display:block; margin:20px auto 0 auto; background:#0c1c3d; color:#f5d37c; border:2px solid #f5d37c; border-radius:8px; padding:10px 22px; font-weight:700; font-size:16px; text-align:center; text-decoration:none; box-shadow:0 2px 8px rgba(37,99,235,.12); transition:.2s; }
	.dc-vcard-btn-white { display:block; margin:60px auto 0 auto; background:#fff;    color:#2563eb; border:2px solid #2563eb; border-radius:8px; padding:10px 22px; font-weight:700; font-size:16px; text-align:center; text-decoration:none; box-shadow:0 2px 8px rgba(37,99,235,.12); transition:.2s; }
	.dc-vcard-btn-black { display:block; margin:60px auto 0 auto; background:#18191a; color:#fff; border:2px solid #fff; border-radius:8px; padding:10px 22px; font-weight:700; font-size:16px; text-align:center; text-decoration:none; box-shadow:0 2px 8px rgba(37,99,235,.12); transition:.2s; }
	.dc-vcard-btn-brown { display:block; margin:60px auto 0 auto; background:#7c6653; color:#fff; border:2px solid #fff; border-radius:8px; padding:10px 22px; font-weight:700; font-size:16px; text-align:center; text-decoration:none; box-shadow:0 2px 8px rgba(37,99,235,.12); transition:.2s; }
	.dc-vcard-btn-luxe:hover { background:#1e40af; }
	.dc-vcard-btn-white:hover { background:#1e40af; }
	.dc-vcard-btn-black:hover { background:#1e40af; }
	.dc-vcard-btn-brown:hover { background:#1e40af; }
	</style>
	</head>
	<body>
	<div class="dc-view-main">
		<div class="dc-card-preview theme-<?php echo esc_attr($theme); ?>" style="position:relative;">
			<?php
			if($theme==='luxe'){ ?>
				<?php if($companyLogo): ?>
					<img src="<?php echo esc_url($companyLogo); ?>" class="dc-logo-img" alt="Logo">
				<?php endif; ?>
				<?php if($personal): ?>
					<img src="<?php echo esc_url($personal); ?>" class="dc-profile-img" alt="Photo">
				<?php endif; ?>
				<div class="dc-name"><?php echo esc_html($name); ?></div>
				<div class="dc-title"><?php echo esc_html($title); ?></div>
				<div class="dc-address"><?php echo esc_html($addr); ?></div>
				<?php if($site): ?>
					<div class="dc-info-box"><?php echo esc_html($site); ?></div>
				<?php endif; ?>
				<?php if($email): ?>
					<div class="dc-info-box"><?php echo esc_html($email); ?></div>
				<?php endif; ?>
				<?php if($phone): ?>
					<div class="dc-info-box"><?php echo esc_html($phone); ?></div>
				<?php endif; ?>
				<div class="dc-socials-row">
					<?php foreach($socials as $n=>$u):if($u): ?>
						<a class="dc-social-icon" style="border:2px solid <?php echo $style['border']; ?>; background:<?php echo $style['bg']; ?>;" href="<?php echo esc_url($u); ?>" target="_blank" rel="noopener" title="<?php echo esc_attr($n); ?>">
							<object data="<?php echo esc_url($icons[$n]); ?>" type="image/svg+xml" style="color:<?php echo $style['icon']; ?>"></object>
						</a>
					<?php endif; endforeach; ?>
				</div>
				<a class="dc-vcard-btn-luxe" href="<?php echo esc_url($vcard_link); ?>" download>Get VCard</a>
			<?php } elseif($theme==='white'){ ?>
				<?php if($companyLogo): ?>
					<img src="<?php echo esc_url($companyLogo); ?>" class="dc-logo-img" alt="Logo">
				<?php endif; ?>
				<?php if($personal): ?>
					<img src="<?php echo esc_url($personal); ?>" class="dc-profile-img theme-white" alt="Photo">
				<?php endif; ?>
				<div class="dc-name"><?php echo esc_html($name); ?></div>
				<div class="dc-title"><?php echo esc_html($title); ?></div>
				<div class="dc-address"><?php echo esc_html($addr); ?></div>
				<?php if($site): ?>
					<div class="dc-info-box"><?php echo esc_html($site); ?></div>
				<?php endif; ?>
				<?php if($email): ?>
					<div class="dc-info-box"><?php echo esc_html($email); ?></div>
				<?php endif; ?>
				<?php if($phone): ?>
					<div class="dc-info-box"><?php echo esc_html($phone); ?></div>
				<?php endif; ?>
				<div class="dc-socials-row theme-white">
					<?php foreach($socials as $n=>$u):if($u): ?>
						<a class="dc-social-icon" style="border:2px solid <?php echo $style['border']; ?>; background:<?php echo $style['bg']; ?>;" href="<?php echo esc_url($u); ?>" target="_blank" rel="noopener" title="<?php echo esc_attr($n); ?>">
							<object data="<?php echo esc_url($icons[$n]); ?>" type="image/svg+xml" style="color:<?php echo $style['icon']; ?>"></object>
						</a>
					<?php endif; endforeach; ?>
				</div>
				<a class="dc-vcard-btn-white" href="<?php echo esc_url($vcard_link); ?>" download>Get VCard</a>
			<?php } elseif($theme==='black'){ ?>
				<?php if($companyLogo): ?>
					<div style="position:relative;width:100%;max-height:240px;overflow:hidden;">
						<img src="<?php echo esc_url($companyLogo); ?>" style="width:130%;height:195px;object-fit:cover;object-position:center;">
						<div style="position:absolute;bottom:0;left:0;width:100%;height:70px;background:linear-gradient(130deg,#18191a 60%,transparent 100%);"></div>
					</div>
				<?php endif; ?>
				<?php if($personal): ?>
					<img src="<?php echo esc_url($personal); ?>" class="dc-profile-img theme-black" alt="Photo">
				<?php endif; ?>
				<div class="dc-name"><?php echo esc_html($name); ?></div>
				<div class="dc-title"><?php echo esc_html($title); ?></div>
				<div class="dc-address"><?php echo esc_html($addr); ?></div>
				<?php if($site): ?>
					<div class="dc-info-box theme-black"><?php echo esc_html($site); ?></div>
				<?php endif; ?>
				<?php if($email): ?>
					<div class="dc-info-box theme-black"><?php echo esc_html($email); ?></div>
				<?php endif; ?>
				<?php if($phone): ?>
					<div class="dc-info-box theme-black"><?php echo esc_html($phone); ?></div>
				<?php endif; ?>
				<div class="dc-socials-row theme-black">
					<?php foreach($socials as $n=>$u):if($u): ?>
						<a class="dc-social-icon" style="border:2px solid <?php echo $style['border']; ?>; background:<?php echo $style['bg']; ?>;" href="<?php echo esc_url($u); ?>" target="_blank" rel="noopener" title="<?php echo esc_attr($n); ?>">
							<object data="<?php echo esc_url($icons[$n]); ?>" type="image/svg+xml" style="color:<?php echo $style['icon']; ?>"></object>
						</a>
					<?php endif; endforeach; ?>
				</div>
				<a class="dc-vcard-btn-black" href="<?php echo esc_url($vcard_link); ?>" download>Get VCard</a>
			<?php } elseif($theme==='brown'){ ?>
				<?php if($companyLogo): ?>
					<img src="<?php echo esc_url($companyLogo); ?>" style="width:94%;max-height:230px;object-fit:cover;object-position:center;margin-top:18px;margin-left:3%;border-radius:18px;" alt="Logo">
				<?php endif; ?>
				<?php if($personal): ?>
					<img src="<?php echo esc_url($personal); ?>" class="dc-profile-img theme-brown" alt="Photo">
				<?php endif; ?>
				<div class="dc-name"><?php echo esc_html($name); ?></div>
				<div class="dc-title"><?php echo esc_html($title); ?></div>
				<div class="dc-address"><?php echo esc_html($addr); ?></div>
				<?php if($site): ?>
					<div class="dc-info-box theme-brown"><?php echo esc_html($site); ?></div>
				<?php endif; ?>
				<?php if($email): ?>
					<div class="dc-info-box theme-brown"><?php echo esc_html($email); ?></div>
				<?php endif; ?>
				<?php if($phone): ?>
					<div class="dc-info-box theme-brown"><?php echo esc_html($phone); ?></div>
				<?php endif; ?>
				<div class="dc-socials-row theme-brown">
					<?php foreach($socials as $n=>$u):if($u): ?>
						<a class="dc-social-icon" style="border:2px solid <?php echo $style['border']; ?>; background:<?php echo $style['bg']; ?>;" href="<?php echo esc_url($u); ?>" target="_blank" rel="noopener" title="<?php echo esc_attr($n); ?>">
							<object data="<?php echo esc_url($icons[$n]); ?>" type="image/svg+xml" style="color:<?php echo $style['icon']; ?>"></object>
						</a>
					<?php endif; endforeach; ?>
				</div>
				<a class="dc-vcard-btn-brown" href="<?php echo esc_url($vcard_link); ?>" download>Get Vcard</a>
			<?php } ?>
		</div>
	</div>
	<?php if ($is_owner): ?>
	<div style="position:fixed;right:16px;bottom:16px;z-index:99999;background:rgba(0,0,0,.5);border:1px solid rgba(255,255,255,.2);border-radius:12px;padding:10px;">
		<div style="font-weight:700;margin-bottom:6px;">Theme</div>
		<?php foreach ($allowed_themes as $k=>$label): ?>
			<a href="#" style="display:block;margin:6px 0;padding:6px 10px;border-radius:999px;border:1px solid rgba(255,255,255,.25);color:#fff;text-decoration:none;cursor:pointer;font-size:13px;white-space:nowrap;<?php echo $k===$theme?'background:#fff;color:#000;border-color:#fff;':''; ?>" data-theme="<?php echo esc_attr($k); ?>"><?php echo esc_html($label); ?></a>
		<?php endforeach; ?>
	</div>
	<script>
	(function(){
		const chips=document.querySelectorAll("[data-theme]");
		chips.forEach(c=>{
			c.addEventListener("click",function(e){
				e.preventDefault();
				const th=this.getAttribute("data-theme");
				const fd=new FormData();
				fd.append("action","msp_set_theme");
				fd.append("card_id","<?php echo esc_attr($card_id); ?>");
				fd.append("theme",th);
				fd.append("security","<?php echo esc_attr($nonce); ?>");
				fetch("<?php echo esc_url(admin_url('admin-ajax.php')); ?>",{method:"POST",body:fd,credentials:"same-origin"})
				.then(r=>r.json()).then(j=>{ if(j&&j.success){ window.location.reload(); } else { alert("خطا در تغییر تم"); } })
				.catch(()=>alert("خطای شبکه"));
			});
		});
	})();
	</script>
	<?php endif; ?>
	<script>
	document.querySelectorAll('.dc-social-icon').forEach(function(link){
		link.addEventListener('click',function(e){
			let url = this.getAttribute('href');
			let title = this.getAttribute('title');
			fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {'Content-Type': 'application/x-www-form-urlencoded'},
				body: 'action=msp_track_click&card_id=<?php echo (int)$card_id; ?>&action_type=' + encodeURIComponent(title)
			});
		});
	});
	</script>
	<script>
	(function(){
		try {
			const fd=new FormData(); fd.append('action','msp_track_view'); fd.append('card_id','<?php echo (int)$card_id; ?>');
			navigator.sendBeacon && navigator.sendBeacon('<?php echo admin_url('admin-ajax.php'); ?>', fd);
		}catch(e){}
	})();
	</script>
	</body>
	</html>
	<?php
}

/* Downloads & Tracking */
add_action('wp_ajax_msp_download_qr', 'msp_download_qr_handler');
add_action('wp_ajax_nopriv_msp_download_qr', 'msp_download_qr_handler');
function msp_download_qr_handler() {
	if (!wp_verify_nonce($_GET['nonce'] ?? '', 'msp_download_qr')) wp_die('Erreur de sécurité');
	$card_id = intval($_GET['card_id'] ?? 0); $card = get_post($card_id);
	if (!$card || $card->post_type !== 'ecard_digital_card') wp_die('Carte non trouvée');
	$card_url = msp_get_page_url_by_slug('card-view') . '?card_id=' . $card_id;
	$qr_url = 'https://chart.googleapis.com/chart?chs=300x300&cht=qr&chl=' . urlencode($card_url);
	if (msp_is_user_logged_in()) msp_track_card_action($card_id, get_current_user_id(), 'qr_downloaded');
	wp_redirect($qr_url); exit;
}
add_action('wp_ajax_msp_download_vcard', 'msp_download_vcard_handler');
add_action('wp_ajax_nopriv_msp_download_vcard', 'msp_download_vcard_handler');
function msp_download_vcard_handler() {
	if (!wp_verify_nonce($_GET['nonce'] ?? '', 'msp_download_vcard')) wp_die('Erreur de sécurité');
	$card_id = intval($_GET['card_id'] ?? 0); $card = get_post($card_id);
	if (!$card || $card->post_type !== 'ecard_digital_card') wp_die('Carte non trouvée');
	$name = get_post_meta($card_id, 'dc_name', true); $title = get_post_meta($card_id, 'dc_title', true);
	$phone = get_post_meta($card_id, 'dc_phone', true); $email = get_post_meta($card_id, 'dc_email', true);
	$address = get_post_meta($card_id, 'dc_address', true); $website = get_post_meta($card_id, 'dc_website', true);
	$vcard = "BEGIN:VCARD\r\n"."VERSION:3.0\r\n"."FN:".$name."\r\n"."TITLE:".$title."\r\n"."TEL:".$phone."\r\n"."EMAIL:".$email."\r\n";
	if ($address) $vcard .= "ADR:;;".$address.";;\r\n";
	if ($website) $vcard .= "URL:".$website."\r\n";
	$vcard .= "END:VCARD\r\n";
	if (msp_is_user_logged_in()) msp_track_card_action($card_id, $card->post_author, 'vcard_downloaded');
	header('Content-Type: text/vcard'); header('Content-Disposition: attachment; filename="'.sanitize_file_name($name).'.vcf"'); echo $vcard; exit;
}
add_action('wp_ajax_msp_track_view', 'msp_track_view_handler');
add_action('wp_ajax_nopriv_msp_track_view', 'msp_track_view_handler');
function msp_track_view_handler() {
	$card_id = intval($_POST['card_id'] ?? 0); $card = get_post($card_id);
	if (!$card || $card->post_type !== 'ecard_digital_card') wp_send_json_error('Carte non trouvée');
	msp_track_card_action($card_id, $card->post_author, 'card_viewed'); wp_send_json_success();
}
add_action('wp_ajax_msp_track_click', 'msp_track_click_handler');
add_action('wp_ajax_nopriv_msp_track_click', 'msp_track_click_handler');
function msp_track_click_handler() {
	$card_id = intval($_POST['card_id'] ?? 0); $action_type = sanitize_text_field($_POST['action_type'] ?? '');
	$card = get_post($card_id); if (!$card || $card->post_type !== 'ecard_digital_card') wp_send_json_error('Carte non trouvée');
	msp_track_card_action($card_id, $card->post_author, $action_type); wp_send_json_success();
}
function msp_track_card_action($card_id, $user_id, $action_type, $action_data = '') {
	global $wpdb; $analytics_table = $wpdb->prefix . 'digital_card_analytics';
	$wpdb->insert($analytics_table, [
		'card_id' => $card_id, 'user_id' => $user_id, 'action_type' => $action_type,
		'action_data' => $action_data, 'ip_address' => $_SERVER['REMOTE_ADDR'] ?? '', 'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? ''
	]);
}

add_action('template_redirect', function() {
	if (function_exists('is_product') && is_product()) {
		$product = wc_get_product(get_the_ID());
		if ($product && has_term('ar-stamp', 'product_cat', $product->get_id())) {
			$choice_url = msp_get_page_url_by_slug('stamp-customize') . '?product_id=' . $product->get_id();
			wp_redirect($choice_url);
			exit;
		}
	}
});

/* Admin overview */
function msp_admin_dashboard_page() {
	global $wpdb;
	$total_cards = $wpdb->get_var("SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = 'ecard_digital_card' AND post_status = 'publish'");
	$total_ar = $wpdb->get_var("SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = 'msp_ar_experience' AND post_status = 'publish'");
	$total_leads = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}digital_card_leads");
	$total_views = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}digital_card_analytics WHERE action_type = 'card_viewed'");
	echo '<div class="wrap"><h1>Tableau de bord MSP</h1><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:20px;margin:20px 0;">
	<div style="background:#fff;padding:20px;border-radius:8px;box-shadow:0 2px 4px rgba(0,0,0,0.1);"><h3>Cartes Digitales</h3><p style="font-size:24px;font-weight:bold;color:#2563eb;">'.$total_cards.'</p></div>
	<div style="background:#fff;padding:20px;border-radius:8px;box-shadow:0 2px 4px rgba(0,0,0,0.1);"><h3>Expériences AR</h3><p style="font-size:24px;font-weight:bold;color:#10b981;">'.$total_ar.'</p></div>
	<div style="background:#fff;padding:20px;border-radius:8px;box-shadow:0 2px 4px rgba(0,0,0,0.1);"><h3>Contacts</h3><p style="font-size:24px;font-weight:bold;color:#f59e0b;">'.$total_leads.'</p></div>
	<div style="background:#fff;padding:20px;border-radius:8px;box-shadow:0 2px 4px rgba(0,0,0,0.1);"><h3>Vues</h3><p style="font-size:24px;font-weight:bold;color:#ef4444;">'.$total_views.'</p></div>
	</div></div>';
}

/* Chat core */
add_shortcode('msp_chat', function(){
	msp_redirect_to_login();
	$user_id = get_current_user_id();
	$thread_id = msp_chat_get_or_create_thread($user_id);
	ob_start(); ?>
	<div style="max-width:900px;margin:24px auto;background:#fff;border-radius:12px;box-shadow:0 8px 20px rgba(0,0,0,.06);padding:16px;">
		<h2 style="margin:0 0 12px;">Chat avec le support</h2>
		<div id="chatBox" style="height:360px;overflow:auto;border:1px solid #e5e7eb;border-radius:8px;padding:12px;margin-bottom:8px;"></div>
		<form id="chatForm" style="display:flex;gap:8px;">
			<?php wp_nonce_field('msp_chat_nonce','msp_chat_nonce'); ?>
			<input type="hidden" name="thread_id" value="<?php echo esc_attr($thread_id); ?>">
			<input type="text" name="message" placeholder="Votre message..." style="flex:1;padding:10px;border:1px solid #d1d5db;border-radius:8px;">
			<button class="button button-primary" type="submit" style="background:#2563eb;color:#fff;border:none;border-radius:8px;padding:10px 16px;">Envoyer</button>
		</form>
	</div>
	<script>
	const box = document.getElementById('chatBox'); const form= document.getElementById('chatForm');
	function render(items){
		box.innerHTML = (items||[]).map(it=>{
			const side = it.sender==='user'?'flex-end':'flex-start';
			const bg   = it.sender==='user'?'#dbeafe':(it.sender==='bot'?'#dcfce7':'#f3f4f6');
			return `<div style="display:flex;justify-content:${side};margin:6px 0"><div style="max-width:70%;background:${bg};border-radius:10px;padding:8px 10px;">${it.message}</div></div>`;
		}).join('');
		box.scrollTop = box.scrollHeight;
	}
	function poll(){ fetch('<?php echo admin_url('admin-ajax.php'); ?>?action=msp_chat_poll&thread_id=<?php echo $thread_id; ?>').then(r=>r.json()).then(d=>{ if(d.success) render(d.data); }); }
	setInterval(poll, 3000); poll();
	form.addEventListener('submit', function(e){
		e.preventDefault(); const fd = new FormData(form); fd.append('action','msp_chat_send_user');
		fetch('<?php echo admin_url('admin-ajax.php'); ?>', { method:'POST', body:fd })
		.then(r=>r.json()).then(d=>{ if(d.success){ form.message.value=''; poll(); }});
	});
	</script>
	<?php return ob_get_clean();
});
add_action('wp_ajax_msp_chat_poll', function(){
	$thread_id = intval($_GET['thread_id'] ?? 0); if (!$thread_id) wp_send_json_error();
	global $wpdb; $m = $wpdb->prefix.'msp_chat_messages';
	$rows = $wpdb->get_results($wpdb->prepare("SELECT sender,message,created_at FROM $m WHERE thread_id=%d ORDER BY id ASC", $thread_id), ARRAY_A);
	wp_send_json_success($rows ?: []);
});
add_action('wp_ajax_msp_chat_send_user', function(){
	if (!wp_verify_nonce($_POST['msp_chat_nonce'] ?? '', 'msp_chat_nonce')) wp_send_json_error('security');
	if (!msp_is_user_logged_in()) wp_send_json_error('noauth');
	$thread_id = intval($_POST['thread_id'] ?? 0); $msg = wp_kses_post($_POST['message'] ?? '');
	if (!$thread_id || !$msg) wp_send_json_error('invalid');
	msp_chat_add_message($thread_id, 'user', $msg); wp_send_json_success();
});
add_action('wp_ajax_add_to_woocommerce_cart', 'msp_add_to_woocommerce_cart');
add_action('wp_ajax_nopriv_add_to_woocommerce_cart', 'msp_add_to_woocommerce_cart');

function msp_add_to_woocommerce_cart() {
    if (empty($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'add_to_cart_nonce')) {
		wp_send_json_error('Invalid nonce'); return;
	}

    $items = json_decode(stripslashes($_POST['items']), true);
    if (!is_array($items)) { wp_send_json_error('Bad items'); }
    if (function_exists('WC') && WC()->cart) {
		WC()->cart->get_cart();
	$stamp_applied = false;
	// پیش‌پردازش ورودی‌های تصویر
$in_stamp_preview = isset($_POST['stamp_preview']) ? (string) $_POST['stamp_preview'] : '';
$in_physical_card = isset($_POST['physical_card']) ? (string) $_POST['physical_card'] : '';
$in_dc_url        = isset($_POST['digital_card_url']) ? (string) $_POST['digital_card_url'] : '';

$stamp_preview_url = '';
$physical_card_url = '';
$digital_card_url  = '';

// اگر data:image باشد → ذخیره در مدیا و دریافت URL
if ($in_stamp_preview) {
	$stamp_preview_url = (stripos($in_stamp_preview, 'data:image') === 0)
		? msp_save_data_url_image($in_stamp_preview, 'stamp-preview.png')
		: esc_url_raw($in_stamp_preview);
}
if ($in_physical_card) {
	$physical_card_url = (stripos($in_physical_card, 'data:image') === 0)
		? msp_save_data_url_image($in_physical_card, 'physical-card.png')
		: esc_url_raw($in_physical_card);
}
if ($in_dc_url) {
	$digital_card_url = esc_url_raw($in_dc_url);
}
foreach ($items as $item) {
    $product_id   = intval($item['product_id']);
    $quantity     = intval($item['quantity'] ?? 1);
    $variation_id = intval($item['variation_id'] ?? 0);
    $variation    = is_array($item['variation'] ?? null) ? ($item['variation']) : [];
    $cart_meta    = is_array($item['meta'] ?? null) ? ($item['meta']) : [];

    if ($stamp_preview_url)  { $cart_meta['msp_stamp_preview']   = $stamp_preview_url; }
if ($physical_card_url)  { $cart_meta['msp_physical_card']   = $physical_card_url; }
if ($digital_card_url)   { $cart_meta['msp_digital_card_url'] = $digital_card_url; }

    WC()->cart->add_to_cart($product_id, $quantity, $variation_id, $variation, $cart_meta);
}
		// خواندن ورودی‌های اضافی ارسالی از JS
$ar_targets_count = intval($_POST['ar_targets_count'] ?? 0);
$dc_material      = sanitize_text_field($_POST['dc_material'] ?? '');
$dc_selected      = ($_POST['dc_selected'] ?? '') === '1';

// قیمت‌ها از تنظیمات (پنل Tarification)
$price_ar_target = floatval(get_option('msp_price_ar_target', '0')); // یک گزینه ساده برای قیمت هر تارگت
$dc_price_bois   = floatval(get_option('msp_dc_price_bois', '0'));
$dc_price_metal  = floatval(get_option('msp_dc_price_metal', '0'));
$dc_price_pvc    = floatval(get_option('msp_dc_price_pvc', '0'));


$stamp_product_id = intval($_POST['stamp_product_id'] ?? 0);
$stamp_size  = strtolower(sanitize_text_field($_POST['stamp_size'] ?? ''));
$stamp_shape = strtolower(sanitize_text_field($_POST['stamp_shape'] ?? ''));
$stamp_ink   = strtolower(sanitize_text_field($_POST['stamp_ink'] ?? ''));

$all_shapes = ['circle','oval','square','rectangle'];
$all_sizes  = ['small','medium','large','xlarge'];
$all_inks   = ['black','green','blue','yellow','red','orange','phosphorGreen','thermal','invisibleBlue','invisibleRed','invisibleGreen'];

$locked_shapes = (array) get_post_meta($stamp_product_id,'_msp_locked_shapes',true);
$locked_sizes  = (array) get_post_meta($stamp_product_id,'_msp_locked_sizes',true);
$locked_inks   = (array) get_post_meta($stamp_product_id,'_msp_locked_inks',true);

$allowed_shapes = array_values(array_diff($all_shapes, $locked_shapes));
$allowed_sizes  = array_values(array_diff($all_sizes,  $locked_sizes));
$allowed_inks   = array_values(array_diff($all_inks,   $locked_inks));

// اگر مقدار انتخابی جزو قفل‌هاست، خنثی‌اش کن تا قیمت اضافه نگیرد
if ($stamp_shape && in_array($stamp_shape, $locked_shapes, true)) $stamp_shape = '';
if ($stamp_size  && in_array($stamp_size,  $locked_sizes,  true)) $stamp_size  = '';
if ($stamp_ink   && in_array($stamp_ink,   $locked_inks,   true)) $stamp_ink   = '';

// محاسبه افزوده قیمت از روی تنظیمات
$ink_map   = msp_parse_kv_lines_to_map(json_decode(get_option('msp_stamp_price_ink_map','[]'), true));
$shape_map = msp_parse_kv_lines_to_map(json_decode(get_option('msp_stamp_price_shape_map','[]'), true));
$size_map  = msp_parse_kv_lines_to_map(json_decode(get_option('msp_stamp_price_size_map','[]'), true));

$extra = 0.0;
if ($stamp_size  && isset($size_map[$stamp_size]))  $extra += floatval($size_map[$stamp_size]);
if ($stamp_shape && isset($shape_map[$stamp_shape]))$extra += floatval($shape_map[$stamp_shape]);
if ($stamp_ink   && isset($ink_map[$stamp_ink]))    $extra += floatval($ink_map[$stamp_ink]);


// اگر محصول مهر از قبل داخل سبد است، همان را آپدیت کن
if ($stamp_product_id > 0 && WC()->cart && is_array(WC()->cart->get_cart())) {
	foreach (WC()->cart->get_cart() as $key => $ci) {
		if (intval($ci['product_id']) === $stamp_product_id) {
			WC()->cart->cart_contents[$key]['msp_stamp_options'] = [
				'size'  => $stamp_size,
				'shape' => $stamp_shape,
				'ink'   => $stamp_ink,
			];
			if ($stamp_preview_url)  { WC()->cart->cart_contents[$key]['msp_stamp_preview']    = $stamp_preview_url; }
			if ($physical_card_url)  { WC()->cart->cart_contents[$key]['msp_physical_card']    = $physical_card_url; }
			if ($digital_card_url)   { WC()->cart->cart_contents[$key]['msp_digital_card_url'] = $digital_card_url; }

			if (!empty(WC()->cart->cart_contents[$key]['data'])) {
				$product_obj = WC()->cart->cart_contents[$key]['data'];
				$product_obj->set_price( floatval($product_obj->get_price('edit')) + $extra );
			}
			$stamp_applied = true;
			break;
		}
	}
	WC()->cart->set_session();
}
// اعمال روی همان آیتم موجود در سبد
if (!$stamp_applied && $stamp_product_id > 0 && $extra > 0) {
	$meta = [
		'msp_stamp_options' => [
			'size'  => $stamp_size,
			'shape' => $stamp_shape,
			'ink'   => $stamp_ink,
		],
	];
	if ($stamp_preview_url)  $meta['msp_stamp_preview']    = $stamp_preview_url;
	if ($physical_card_url)  $meta['msp_physical_card']    = $physical_card_url;
	if ($digital_card_url)   $meta['msp_digital_card_url'] = $digital_card_url;

	$added_key = WC()->cart->add_to_cart($stamp_product_id, 1, 0, [], $meta);
	if ($added_key && !empty(WC()->cart->cart_contents[$added_key]['data'])) {
		$p = WC()->cart->cart_contents[$added_key]['data'];
		$p->set_price( floatval($p->get_price('edit')) + $extra );
		WC()->cart->set_session();
	}
}


// ساخت لیست فی‌ها
$fees = [];

// Mapهای قیمت آپشن مهر از تنظیمات
$ink_lines   = json_decode(get_option('msp_stamp_price_ink_map','[]'), true);
$shape_lines = json_decode(get_option('msp_stamp_price_shape_map','[]'), true);
$size_lines  = json_decode(get_option('msp_stamp_price_size_map','[]'), true);

$ink_map   = msp_parse_kv_lines_to_map(is_array($ink_lines)?$ink_lines:[]);
$shape_map = msp_parse_kv_lines_to_map(is_array($shape_lines)?$shape_lines:[]);
$size_map  = msp_parse_kv_lines_to_map(is_array($size_lines)?$size_lines:[]);

$stamp_size  = strtolower(sanitize_text_field($_POST['stamp_size'] ?? ''));
$stamp_shape = strtolower(sanitize_text_field($_POST['stamp_shape'] ?? ''));
$stamp_ink   = strtolower(sanitize_text_field($_POST['stamp_ink'] ?? ''));


// فی کارت دیجیتال (اختیاری: بر اساس جنس)
if ($dc_selected) {
	$dc_amount = 0.0;
	if ($dc_material === 'bois')  $dc_amount = $dc_price_bois;
	elseif ($dc_material === 'metal') $dc_amount = $dc_price_metal;
	elseif ($dc_material === 'pvc')   $dc_amount = $dc_price_pvc;
	// اگر جنسی انتخاب نشده بود ولی باید فی ثابت داشته باشی، اینجا مقدار بده
	if ($dc_amount > 0) {
		$fees[] = ['label' => 'Digital Card', 'amount' => $dc_amount];
	}
}

// فی تارگت‌ها
if ($ar_targets_count > 0 && $price_ar_target > 0) {
	$fees[] = ['label' => 'AR Targets x' . $ar_targets_count, 'amount' => $ar_targets_count * $price_ar_target];
}

// ذخیره در سشن تا در محاسبه سبد اعمال شود
if (function_exists('WC') && WC()->session) {
	WC()->session->set('msp_fees', $fees);
}

// اگر هیچ محصولی اضافه نشده اما Fee داریم، یک آیتم Service اضافه کن
// اگر هیچ محصولی اضافه نشده اما Fee داریم، یک آیتم Service اضافه کن
if (WC()->cart->is_empty() && !empty($fees)) {
	$svc_id = intval(get_option('msp_service_product_id', 0));
	if ($svc_id > 0) {
		WC()->cart->add_to_cart($svc_id, 1);
	}
}

// اطمینان از اتصال متاها به حداقل یک آیتم (ترجیحاً محصول مهر)
if ($stamp_preview_url || $physical_card_url || $digital_card_url) {
	$attached = false;
	if (WC()->cart && is_array(WC()->cart->get_cart())) {
		foreach (WC()->cart->get_cart() as $key => $ci) {
			$isStamp = ($stamp_product_id > 0 && intval($ci['product_id']) === $stamp_product_id);
			if ($isStamp || !$attached) {
				if ($stamp_preview_url)  WC()->cart->cart_contents[$key]['msp_stamp_preview']    = $stamp_preview_url;
				if ($physical_card_url)  WC()->cart->cart_contents[$key]['msp_physical_card']    = $physical_card_url;
				if ($digital_card_url)   WC()->cart->cart_contents[$key]['msp_digital_card_url'] = $digital_card_url;
				$attached = true;
				if ($isStamp) break;
			}
		}
		WC()->cart->set_session();
	}
}

wp_send_json_success([
	'cart_count' => WC()->cart->get_cart_contents_count(),
	'total'      => WC()->cart->get_cart_total()
]);
return;
}
wp_send_json_error('Cart unavailable', 500);
}

add_action('woocommerce_cart_calculate_fees', function($cart){
	if (is_admin() && !defined('DOING_AJAX')) return;
	if (!WC()->session) return;
	$fees = WC()->session->get('msp_fees', []);
	if (!is_array($fees) || empty($fees)) return;
	foreach ($fees as $fee) {
		$label  = isset($fee['label']) ? $fee['label'] : '';
		$amount = isset($fee['amount']) ? floatval($fee['amount']) : 0;
		if ($label && $amount > 0) {
			$cart->add_fee($label, $amount, false); // false = بدون مالیات
		}
	}
});

add_action('wp_ajax_get_product_price', 'msp_get_product_price');
add_action('wp_ajax_nopriv_get_product_price', 'msp_get_product_price');

add_shortcode('msp_stamp_customize_choice', function(){
	$product_id = intval($_GET['product_id'] ?? 0);
	$self_url = msp_get_page_url_by_slug('stamp-customizer') . '?product_id=' . $product_id;
	$nonce = wp_create_nonce('msp_stamp_request');
	ob_start(); ?>
	<div style="max-width:800px;margin:24px auto;background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:16px;">
		<h2 style="margin:0 0 10px;">Choisissez votre méthode</h2>
		<div style="display:flex;gap:12px;flex-wrap:wrap;">
			<a href="<?php echo esc_url($self_url); ?>" class="button" style="background:#2563eb;color:#fff;border:none;border-radius:8px;padding:10px 14px;text-decoration:none;">Je personnalise moi‑même</a>
			<button id="btnCompany" class="button" style="background:#10b981;color:#fff;border:none;border-radius:8px;padding:10px 14px;cursor:pointer;">Confier à l’entreprise</button>
		</div>
		<form id="mspCompanyForm" style="display:none;margin-top:16px;display:grid;gap:10px;" enctype="multipart/form-data">
			<input type="hidden" name="action" value="msp_save_stamp_request">
			<input type="hidden" name="security" value="<?php echo esc_attr($nonce); ?>">
			<input type="hidden" name="product_id" value="<?php echo esc_attr($product_id); ?>">
			<label>Logo (PNG/JPG)<br><input type="file" name="logo" accept="image/*" required></label>
			<label>Texte souhaité<br><textarea name="requested_text" rows="4" required></textarea></label>
			<label>Couleur d’encre<br>
				<select name="ink_color" required>
					<option value="black">Noir</option>
					<option value="blue">Bleu</option>
					<option value="red">Rouge</option>
					<option value="green">Vert</option>
					<option value="invisibleRed">Invisible rouge</option>
					<option value="invisibleBlue">Invisible bleu</option>
				</select>
			</label>
			<button type="submit" class="button" style="background:#111827;color:#fff;border:none;border-radius:8px;padding:10px 14px;">Envoyer</button>
			<div id="mspReqMsg" style="display:none;font-weight:700;"></div>
		</form>
	</div>
	<script>
	document.getElementById('btnCompany').addEventListener('click', function(){
		document.getElementById('mspCompanyForm').style.display='grid';
	});
	document.getElementById('mspCompanyForm').addEventListener('submit', function(e){
		e.preventDefault();
		const form = this, msg = document.getElementById('mspReqMsg');
		const fd = new FormData(form);
		fetch('<?php echo admin_url('admin-ajax.php'); ?>', { method:'POST', body:fd, credentials:'same-origin' })
		.then(r=>r.json()).then(j=>{
			if(j && j.success){
				msg.style.display='block'; msg.style.color='#16a34a';
				msg.textContent='Demande envoyée. Merci !';
				setTimeout(()=>{ window.location.href = '<?php echo esc_url(home_url('/')); ?>'; }, 1200);
			}else{
				msg.style.display='block'; msg.style.color='#dc2626';
				msg.textContent = (j && j.data) ? j.data : 'Erreur';
			}
		}).catch(()=>{ msg.style.display='block'; msg.style.color='#dc2626'; msg.textContent='Erreur réseau'; });
	});
	</script>
	<?php return ob_get_clean();
});

add_action('wp_ajax_msp_save_stamp_request','msp_save_stamp_request_handler');
add_action('wp_ajax_nopriv_msp_save_stamp_request','msp_save_stamp_request_handler');
function msp_save_stamp_request_handler(){
	if (!wp_verify_nonce($_POST['security'] ?? '', 'msp_stamp_request')) wp_send_json_error('Sécurité', 400);
	$product_id = intval($_POST['product_id'] ?? 0);
	$requested_text = sanitize_textarea_field($_POST['requested_text'] ?? '');
	$ink_color = sanitize_text_field($_POST['ink_color'] ?? '');
	if (!$requested_text || !$ink_color) wp_send_json_error('Champs requis manquants', 400);

	$logo_url = '';
	if (!empty($_FILES['logo']['name'])) {
		$up = wp_handle_upload($_FILES['logo'], ['test_form'=>false]);
		if (!isset($up['error'])) $logo_url = $up['url'];
	}

	$title = 'Demande tampon - ' . current_time('mysql');
	$post_id = wp_insert_post([
		'post_type'   => 'msp_stamp_request',
		'post_title'  => $title,
		'post_status' => 'publish',
		'post_content'=> $requested_text,
		'post_author' => get_current_user_id() ?: 0,
	]);
	if (is_wp_error($post_id) || !$post_id) wp_send_json_error('Échec enregistrement', 500);

	if ($product_id) update_post_meta($post_id, 'product_id', $product_id);
	if ($ink_color)  update_post_meta($post_id, 'ink_color', $ink_color);
	if ($logo_url)   update_post_meta($post_id, 'logo_url', $logo_url);

	// (اختیاری) ایمیل به ادمین
	// msp_send_simple_email(get_option('admin_email'), 'Nouvelle demande tampon', 'ID: '.$post_id);

	wp_send_json_success(['ok'=>true]);
}

function msp_chat_get_or_create_thread($user_id){
	global $wpdb; $t = $wpdb->prefix.'msp_chat_threads';
	$thread_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE user_id=%d LIMIT 1", $user_id));
	if ($thread_id) return intval($thread_id);
	$wpdb->insert($t, ['user_id'=>$user_id, 'created_at'=>current_time('mysql')]);
	return intval($wpdb->insert_id);
}
function msp_chat_add_message($thread_id, $sender, $message){
	global $wpdb; $m = $wpdb->prefix.'msp_chat_messages';
	$wpdb->insert($m, ['thread_id'=>$thread_id,'sender'=>$sender,'message'=>$message,'created_at'=>current_time('mysql')]);
	return intval($wpdb->insert_id);
}
function msp_chat_send_invoice_message($user_id, $card_id, $data=[]){
	$thread = msp_chat_get_or_create_thread($user_id);
	$msg = "Votre reçu a été enregistré.<br>Numéro de carte: #{$card_id}";
	if (!empty($data['targets'])) $msg .= "<br>Nombre de cibles AR: ".intval($data['targets']);
	msp_chat_add_message($thread, 'bot', $msg);
}

/* Floating chat widget */
add_action('wp_footer', function(){
	$logged = is_user_logged_in();
	$login_url = msp_get_page_url_by_slug('login') . '?redirect=' . urlencode($_SERVER['REQUEST_URI'] ?? '/');
	?>
	<div id="mspChatFab" style="position:fixed;right:16px;bottom:16px;z-index:9999;">
		<button id="mspChatFabBtn" style="background:#2563eb;color:#fff;border:none;border-radius:999px;width:56px;height:56px;box-shadow:0 8px 20px rgba(37,99,235,.4);cursor:pointer;">💬</button>
		<div id="mspChatPanel" style="display:none;position:fixed;right:16px;bottom:80px;width:320px;max-height:60vh;background:#fff;border:1px solid #e5e7eb;border-radius:12px;box-shadow:0 10px 25px rgba(0,0,0,.15);overflow:hidden;z-index:9999;">
			<div style="background:#2563eb;color:#fff;padding:10px 12px;font-weight:700;display:flex;justify-content:space-between;align-items:center;">
				<span>Chat</span><button id="mspChatClose" style="background:transparent;border:none;color:#fff;font-size:18px;cursor:pointer;">×</button>
			</div>
			<div id="mspChatBody" style="height:280px;overflow:auto;padding:10px;"></div>
			<?php if ($logged): ?>
			<form id="mspChatSend" style="display:flex;gap:6px;padding:10px;border-top:1px solid #e5e7eb;">
				<?php wp_nonce_field('msp_chat_nonce','msp_chat_nonce'); ?>
				<input type="text" name="message" placeholder="Votre message..." style="flex:1;padding:8px;border:1px solid #d1d5db;border-radius:8px;">
				<button style="background:#2563eb;color:#fff;border:none;border-radius:8px;padding:8px 12px;cursor:pointer;">Envoyer</button>
			</form>
			<?php else: ?>
			<div style="padding:10px;border-top:1px solid #e5e7eb;text-align:center;"><a href="<?php echo esc_url($login_url); ?>">Se connecter pour chatter</a></div>
			<?php endif; ?>
		</div>
	</div>
	<script>
	(function(){
		const btn=document.getElementById('mspChatFabBtn'); const panel=document.getElementById('mspChatPanel'); const close=document.getElementById('mspChatClose');
		btn.addEventListener('click', ()=>{ panel.style.display = (panel.style.display==='block'?'none':'block'); if (panel.style.display==='block') poll(); });
		close.addEventListener('click', ()=> panel.style.display='none');
		<?php if ($logged): $thread = msp_chat_get_or_create_thread(get_current_user_id()); ?>
		const body=document.getElementById('mspChatBody'); function render(items){ body.innerHTML=(items||[]).map(it=>{ const side=it.sender==='user'?'flex-end':'flex-start'; const bg=it.sender==='user'?'#dbeafe':(it.sender==='bot'?'#dcfce7':'#f3f4f6'); return `<div style="display:flex;justify-content:${side};margin:6px 0"><div style="max-width:80%;background:${bg};border-radius:10px;padding:8px 10px;">${it.message}</div></div>`; }).join(''); body.scrollTop=body.scrollHeight; }
		function poll(){ fetch('<?php echo admin_url('admin-ajax.php'); ?>?action=msp_chat_poll&thread_id=<?php echo $thread; ?>').then(r=>r.json()).then(d=>{ if(d.success) render(d.data); }); }
		setInterval(poll, 5000);
		document.getElementById('mspChatSend').addEventListener('submit', function(e){ e.preventDefault(); const fd=new FormData(this); fd.append('action','msp_chat_send_user'); fd.append('thread_id','<?php echo $thread; ?>'); fetch('<?php echo admin_url('admin-ajax.php'); ?>',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{ if(d.success){ this.message.value=''; poll(); } }); });
		<?php endif; ?>
	})();
	</script>
	<?php
});

/* Floating dashboard button */
add_action('wp_footer', function () {
	if (is_page() && get_queried_object() && get_queried_object()->post_name === 'card-view') return;
	$dash_url = msp_get_page_url_by_slug('dashboard');
	$login_url = msp_get_page_url_by_slug('login');
	$href = is_user_logged_in() ? $dash_url : $login_url;
	echo '<div id="msp-floating-dash" style="position:fixed;right:16px;bottom:80px;z-index:9998;"><a href="' . esc_url($href) . '" style="display:inline-block;background:#111;color:#fff;padding:10px 14px;border-radius:999px;text-decoration:none;font-weight:600;box-shadow:0 6px 24px rgba(0,0,0,.25)">Tableau de bord</a></div>';
});

/* MIME Types */
add_filter('upload_mimes', function($mimes) {
	$mimes['vcf'] = 'text/vcard'; $mimes['glb'] = 'model/gltf-binary';
	return $mimes;
});

/* Classic editor for ar-stamp products */
add_filter('use_block_editor_for_post_type', function($use_block_editor, $post_type) {
	if ($post_type === 'product') return false;
	return $use_block_editor;
}, 10, 2);

/* Email helper */
function msp_send_simple_email($to, $subject, $message){
	if (!$to) return;
	$headers = ['Content-Type: text/html; charset=UTF-8'];
	wp_mail($to, $subject, wpautop($message), $headers);
}

add_filter('woocommerce_loop_add_to_cart_link', function($button, $product) {
	if ($product && has_term('ar-stamp', 'product_cat', $product->get_id())) {
		$choice_url = msp_get_page_url_by_slug('stamp-customize') . '?product_id=' . $product->get_id();
		return '<a href="' . esc_url($choice_url) . '" class="button">Personnaliser</a>';
	}
	return $button;
}, 10, 2);

add_filter('woocommerce_get_item_data', function($data, $cart_item){
	$ink_map   = msp_parse_kv_lines_to_map(json_decode(get_option('msp_stamp_price_ink_map','[]'), true));
	$shape_map = msp_parse_kv_lines_to_map(json_decode(get_option('msp_stamp_price_shape_map','[]'), true));
	$size_map  = msp_parse_kv_lines_to_map(json_decode(get_option('msp_stamp_price_size_map','[]'), true));

	if (!empty($cart_item['msp_stamp_options']) && is_array($cart_item['msp_stamp_options'])) {
		$opts = $cart_item['msp_stamp_options'];
		if (!empty($opts['size']))  {
			$val = wc_clean($opts['size']);
			$amt = isset($size_map[strtolower($val)]) ? floatval($size_map[strtolower($val)]) : 0;
			$data[] = ['name' => __('Taille','woocommerce'), 'value' => $val . ($amt>0 ? ' (+' . wc_price($amt) . ')' : '')];
		}
		if (!empty($opts['shape'])) {
			$val = wc_clean($opts['shape']);
			$amt = isset($shape_map[strtolower($val)]) ? floatval($shape_map[strtolower($val)]) : 0;
			$data[] = ['name' => __('Forme','woocommerce'), 'value' => $val . ($amt>0 ? ' (+' . wc_price($amt) . ')' : '')];
		}
		if (!empty($opts['ink']))   {
			$val = wc_clean($opts['ink']);
			$amt = isset($ink_map[strtolower($val)]) ? floatval($ink_map[strtolower($val)]) : 0;
			$data[] = ['name' => __('Encre','woocommerce'), 'value' => $val . ($amt>0 ? ' (+' . wc_price($amt) . ')' : '')];
		}
	}
	// نمایش عکس مهر کاستوم شده
    if (!empty($cart_item['msp_stamp_preview'])) {
        $url = esc_url($cart_item['msp_stamp_preview']);
        $data[] = [
            'name'  => __('Aperçu du tampon', 'woocommerce'),
            'value' => '<img src="' . $url . '" style="max-width:110px; border-radius:7px; border:1px solid #eee" />',
            'display' => '<img src="' . $url . '" style="max-width:110px; border-radius:7px; border:1px solid #eee" />'
        ];
    }
    // نمایش کارت فیزیکی (عکس)
    if (!empty($cart_item['msp_physical_card'])) {
        $url = esc_url($cart_item['msp_physical_card']);
        $data[] = [
            'name'  => __('Carte physique', 'woocommerce'),
            'value' => '<img src="' . $url . '" style="max-width:110px; border-radius:7px; border:1px solid #eee" />',
            'display' => '<img src="' . $url . '" style="max-width:110px; border-radius:7px; border:1px solid #eee" />'
        ];
    }
    // نمایش لینک کارت دیجیتال
    if (!empty($cart_item['msp_digital_card_url'])) {
        $url = esc_url($cart_item['msp_digital_card_url']);
        $data[] = [
            'name'  => __('Carte digitale', 'woocommerce'),
            'value' => '<a href="' . $url . '" target="_blank" style="color:#2563eb;font-weight:bold">' . esc_html($url) . '</a>',
            'display' => '<a href="' . $url . '" target="_blank" style="color:#2563eb;font-weight:bold">' . esc_html($url) . '</a>'
        ];
    }
	return $data;
}, 10, 2);

add_shortcode('msp_cart_custom_preview', function() {
    // آیا ووکامرس و سبد خرید موجود است؟
    if (!function_exists('WC') || !WC()->cart) return '';
    $cart = WC()->cart->get_cart();
    if (empty($cart)) return '';

    ob_start();
    echo '<div style="margin:24px 0"><h3>Votre commande</h3>';
    foreach ($cart as $item) {
		// عکس مهر
		if (!empty($item['msp_stamp_preview'])) {
			$url = esc_url($item['msp_stamp_preview']);
			echo '<div style="margin-bottom:12px"><strong>La photo de tampon :</strong><br><img src="'.$url.'" style="max-width:130px;border-radius:8px;border:1px solid #eee"></div>';
		} else {
			echo '<div style="margin-bottom:12px; color:red;"><strong>La photo de tampon :</strong> <span>— هیچ دیتایی برای مهر دریافت نشد —</span></div>';
		}
		// کارت فیزیکی
		if (!empty($item['msp_physical_card'])) {
			$url = esc_url($item['msp_physical_card']);
			echo '<div style="margin-bottom:12px"><strong>Physical carte :</strong><br><img src="'.$url.'" style="max-width:130px;border-radius:8px;border:1px solid #eee"></div>';
		} else {
			echo '<div style="margin-bottom:12px; color:red;"><strong>Physical carte :</strong> <span>— هیچ دیتایی برای کارت فیزیکی نیست —</span></div>';
		}
		// کارت دیجیتال
		if (!empty($item['msp_digital_card_url'])) {
			$url = esc_url($item['msp_digital_card_url']);
			echo '<div style="margin-bottom:12px"><strong>Digital carte :</strong><br><a href="'.$url.'" target="_blank">'.$url.'</a></div>';
		} else {
			echo '<div style="margin-bottom:12px; color:red;"><strong>Digital carte :</strong> <span>— هیچ دیتایی برای کارت دیجیتال نیست —</span></div>';
		}
	}
    echo '</div>';
    return ob_get_clean();
});

add_action('wp_ajax_msp_get_dc','msp_get_dc_handler');
add_action('wp_ajax_msp_update_digital_card','msp_update_digital_card_handler');
add_action('wp_ajax_msp_get_ar_target','msp_get_ar_target_handler');
add_action('wp_ajax_msp_update_ar_target','msp_update_ar_target_handler');

function msp_get_dc_handler(){
	if(!is_user_logged_in()) wp_send_json_error('noauth',403);
	$card_id=intval($_POST['card_id']??0);
	if(!$card_id || get_post_type($card_id)!=='ecard_digital_card') wp_send_json_error('bad',400);
	if(intval(get_post_field('post_author',$card_id))!==get_current_user_id()) wp_send_json_error('forbidden',403);
	wp_send_json_success([
		'dc_name'=>get_post_meta($card_id,'dc_name',true),
		'dc_title'=>get_post_meta($card_id,'dc_title',true),
		'dc_phone'=>get_post_meta($card_id,'dc_phone',true),
		'dc_email'=>get_post_meta($card_id,'dc_email',true),
		'dc_address'=>get_post_meta($card_id,'dc_address',true),
		'dc_website'=>get_post_meta($card_id,'dc_website',true),
		'dc_linkedin'=>get_post_meta($card_id,'dc_linkedin',true),
	]);
}

function msp_update_digital_card_handler(){
	if(!is_user_logged_in()) wp_send_json_error('noauth',403);
	if(!wp_verify_nonce($_POST['msp_update_dc_nonce']??'','msp_update_dc')) wp_send_json_error('badnonce',400);
	$card_id=intval($_POST['card_id']??0);
	if(!$card_id || get_post_type($card_id)!=='ecard_digital_card') wp_send_json_error('bad',400);
	if(intval(get_post_field('post_author',$card_id))!==get_current_user_id()) wp_send_json_error('forbidden',403);
	$fields=['dc_name','dc_title','dc_phone','dc_email','dc_address','dc_website','dc_linkedin'];
	foreach($fields as $f){
		$val = in_array($f,['dc_address']) ? sanitize_textarea_field($_POST[$f]??'') :
		       (in_array($f,['dc_website','dc_linkedin']) ? esc_url_raw($_POST[$f]??'') :
		        sanitize_text_field($_POST[$f]??''));
		update_post_meta($card_id,$f,$val);
	}
	// optional new files
	foreach(['dc_company_logo'=>'image','dc_personal_photo'=>'image'] as $key=>$type){
		if(!empty($_FILES[$key]['name'])){
			$up = wp_handle_upload($_FILES[$key], ['test_form'=>false]);
			if(!isset($up['error'])) update_post_meta($card_id,$key,$up['url']);
		}
	}
	wp_send_json_success(['ok'=>true]);
}

function msp_get_ar_target_handler(){
	if(!is_user_logged_in()) wp_send_json_error('noauth',403);
	$card_id=intval($_POST['card_id']??0);
	$idx=intval($_POST['target_index']??1);
	// آخرین تجربه AR مربوط به این کارت
	$q=new WP_Query(['post_type'=>'msp_ar_experience','author'=>get_current_user_id(),'posts_per_page'=>1,'orderby'=>'date','order'=>'DESC','meta_query'=>[['key'=>'ar_card_id','value'=>$card_id,'compare'=>'=']]]);
	if(!$q->have_posts()) wp_send_json_error('notfound',404);
	$q->the_post(); $raw=get_post_meta(get_the_ID(),'ar_targets',true); wp_reset_postdata();
	$arr=json_decode($raw,true)?:[];
	$t=$arr[$idx]??[];
	wp_send_json_success([
		'business_card_url'=>$t['business_card_url']??'',
		'google_survey_url'=>$t['google_survey_url']??'',
	]);
}

function msp_update_ar_target_handler(){
	if(!is_user_logged_in()) wp_send_json_error('noauth',403);
	if(!wp_verify_nonce($_POST['msp_update_ar_nonce']??'','msp_update_ar')) wp_send_json_error('badnonce',400);
	$card_id=intval($_POST['card_id']??0);
	$idx=intval($_POST['target_index']??1);
	$q=new WP_Query(['post_type'=>'msp_ar_experience','author'=>get_current_user_id(),'posts_per_page'=>1,'orderby'=>'date','order'=>'DESC','meta_query'=>[['key'=>'ar_card_id','value'=>$card_id,'compare'=>'=']]]);
	if(!$q->have_posts()) wp_send_json_error('notfound',404);
	$q->the_post(); $post_id=get_the_ID(); $raw=get_post_meta($post_id,'ar_targets',true); wp_reset_postdata();
	$arr=json_decode($raw,true)?:[];
	if(empty($arr[$idx])) $arr[$idx]=['image'=>'','video_de'=>'','video_fr'=>'','video_en'=>'','video_es'=>'','model'=>'','audio'=>'','business_card_url'=>'','google_survey_url'=>''];
	// urls
	$arr[$idx]['business_card_url'] = esc_url_raw($_POST['business_card_url']??'');
	$arr[$idx]['google_survey_url'] = esc_url_raw($_POST['google_survey_url']??'');
	// files
	foreach(['image','video_de','video_fr','video_en','video_es','model','audio'] as $k){
		if(!empty($_FILES[$k]['name'])){
			$up=wp_handle_upload($_FILES[$k], ['test_form'=>false]);
			if(!isset($up['error'])) $arr[$idx][$k]=$up['url'];
		}
	}
	update_post_meta($post_id,'ar_targets', wp_json_encode($arr));
	wp_send_json_success(['ok'=>true]);
}

add_action('woocommerce_checkout_create_order_line_item', function($item, $cart_item_key, $values, $order){
	$keys = ['msp_stamp_preview','msp_physical_card','msp_digital_card_url','msp_stamp_options'];
	foreach ($keys as $k) {
		if (!empty($values[$k])) {
			$item->add_meta_data($k, $values[$k], true);
		}
	}
}, 10, 4);

/* Plans & quotas (refined with unlimited users + pretty errors) */
if (!function_exists('msp_plans_catalog')) {

	function msp_plans_catalog(){
		return [
			'starter'  => ['title'=>'Starter','cards'=>1,  'stamps'=>1,  'links'=>10,  'export_csv'=>false, 'analytics_full'=>false],
			'pro'      => ['title'=>'Pro',    'cards'=>3,  'stamps'=>3,  'links'=>30,  'export_csv'=>true,  'analytics_full'=>true ],
			'business' => ['title'=>'Business','cards'=>20,'stamps'=>20, 'links'=>100, 'export_csv'=>true,  'analytics_full'=>true ],
		];
	}

	function msp_get_user_plan(int $user_id){
		$plan = get_user_meta($user_id, 'msp_plan', true);
		return $plan ?: 'starter';
	}

	function msp_set_user_plan(int $user_id, string $plan, $expire_ts = null){
		$plans = msp_plans_catalog();
		if (!isset($plans[$plan])) $plan = 'starter';
		update_user_meta($user_id, 'msp_plan', $plan);
		if ($expire_ts) update_user_meta($user_id, 'msp_plan_expire', intval($expire_ts));
		else delete_user_meta($user_id, 'msp_plan_expire');
	}

	function msp_get_user_quotas(int $user_id){
		$plan = msp_get_user_plan($user_id);
		$catalog = msp_plans_catalog();
		return $catalog[$plan] ?? $catalog['starter'];
	}

	function msp_get_user_usage(int $user_id){
		$cards  = (int) count(get_posts(['post_type'=>'ecard_digital_card','author'=>$user_id,'posts_per_page'=>-1,'post_status'=>'publish']));
		$stamps = (int) count(get_posts(['post_type'=>'msp_ar_experience','author'=>$user_id,'posts_per_page'=>-1,'post_status'=>'publish']));
		return ['cards'=>$cards,'stamps'=>$stamps];
	}

	/* Unlimited user detector */
	function msp_user_has_unlimited(int $user_id){
		if (!$user_id) return false;
		// by user meta flag
		if (get_user_meta($user_id,'msp_unlimited',true) === '1') return true;
		// by email list (option) or hardcoded fallback
		$email = strtolower((string) get_the_author_meta('user_email', $user_id));
		if (!$email) return false;
		$opt  = strtolower((string) get_option('msp_unlimited_emails','')); // comma-separated emails in admin
		$list = array_filter(array_map('trim', explode(',', $opt)));
		$hard = ['mainatayi@gmail.com']; // ← ایمیل خودت را اینجا هم می‌توانی بگذاری
		return in_array($email, $list, true) || in_array($email, $hard, true);
	}

	/* Pretty error box (as HTML string) */
	function msp_quota_error_box(string $title, string $message, array $actions = []){
		// $actions: [['label'=>'Passer à Pro','url'=>'...'], ...]
		$btns = '';
		foreach ($actions as $a){
			$label = esc_html($a['label'] ?? 'OK');
			$url   = esc_url($a['url'] ?? '#');
			$btns .= '<a href="'.$url.'" style="display:inline-block;background:#2563eb;color:#fff;padding:8px 12px;border-radius:8px;text-decoration:none;font-weight:700;box-shadow:0 2px 8px rgba(37,99,235,.15);margin:6px 6px 0 0">'.$label.'</a>';
		}
		return '<div style="max-width:640px;margin:16px auto;background:#fff;border:1px solid #e5e7eb;border-left:4px solid #ef4444;border-radius:12px;padding:16px;box-shadow:0 10px 25px rgba(0,0,0,.06)">
			<div style="display:flex;gap:10px;align-items:flex-start">
				<div style="width:12px;height:12px;border-radius:50%;background:#ef4444;margin-top:6px"></div>
				<div>
					<div style="font-weight:900;color:#111827;font-size:16px;margin-bottom:6px">'.esc_html($title).'</div>
					<div style="color:#374151;line-height:1.6">'.wp_kses_post($message).'</div>
					<div style="margin-top:10px">'.$btns.'</div>
				</div>
			</div>
		</div>';
	}

	/* Build upgrade actions from SKUs if available */
	function msp_build_upgrade_actions(){
		$actions = [];
		if (function_exists('wc_get_product_id_by_sku')){
			$pro_id = wc_get_product_id_by_sku('plan-pro');
			$bus_id = wc_get_product_id_by_sku('plan-business');
			if ($pro_id) $actions[] = ['label'=>'Passer à Pro','url'=>get_permalink($pro_id)];
			if ($bus_id) $actions[] = ['label'=>'Passer à Business','url'=>get_permalink($bus_id)];
		}
		return $actions ?: [['label'=>'Voir les plans','url'=>home_url('/')]];
	}

	/* Auto-downgrade on expiry */
	add_action('init', function(){
		if (!is_user_logged_in()) return;
		$uid = get_current_user_id();
		$exp = (int) get_user_meta($uid,'msp_plan_expire', true);
		if ($exp && time() > $exp){
			msp_set_user_plan($uid, 'starter', null);
		}
	});

	/* WooCommerce: activate plan on order completed (by SKU) */
	add_action('woocommerce_order_status_completed', function($order_id){
		if (!function_exists('wc_get_order')) return;
		$order = wc_get_order($order_id); if (!$order) return;
		$user_id = $order->get_user_id(); if (!$user_id) return;

		$plan_map = [
			'plan-starter'  => ['plan'=>'starter','days'=>0],
			'plan-pro'      => ['plan'=>'pro',    'days'=>30],
			'plan-business' => ['plan'=>'business','days'=>30],
		];
		foreach ($order->get_items() as $item){
			$product = $item->get_product(); if (!$product) continue;
			$sku = $product->get_sku();
			if (isset($plan_map[$sku])){
				$days = (int) $plan_map[$sku]['days'];
				$expire = $days>0 ? (time() + $days*DAY_IN_SECONDS) : null;
				msp_set_user_plan($user_id, $plan_map[$sku]['plan'], $expire);
				break;
			}
		}
	});

	/* Dashboard banner (unchanged layout, still nice) */
	add_filter('the_content', function($content){
		if (!is_user_logged_in()) return $content;
		$obj = get_queried_object();
		if (!$obj || empty($obj->post_name)) return $content;
		if ($obj->post_name === 'dashboard'){
			$user_id = get_current_user_id();
			$quota = msp_get_user_quotas($user_id);
			$usage = msp_get_user_usage($user_id);
			$plan  = ucfirst(msp_get_user_plan($user_id));
			$actions = msp_build_upgrade_actions();
			$cta1 = isset($actions[0]) ? '<a href="'.esc_url($actions[0]['url']).'" style="background:#10b981;color:#fff;border:none;border-radius:8px;padding:8px 12px;text-decoration:none;font-weight:700">'.$actions[0]['label'].'</a>' : '';
			$cta2 = isset($actions[1]) ? '<a href="'.esc_url($actions[1]['url']).'" style="background:#111827;color:#fff;border:none;border-radius:8px;padding:8px 12px;text-decoration:none;font-weight:700">'.$actions[1]['label'].'</a>' : '';
			$panel = '<div style="background:#fff;border-radius:12px;box-shadow:0 4px 6px rgba(0,0,0,.06);padding:16px;margin:16px 0;display:grid;grid-template-columns:repeat(4,1fr);gap:12px;">
				<div><div style="color:#6b7280;">Plan</div><div style="font-weight:800">'.$plan.'</div></div>
				<div><div style="color:#6b7280;">Cartes</div><div>'.intval($usage['cards']).' / '.intval($quota['cards']).'</div></div>
				<div><div style="color:#6b7280;">Tampons AR</div><div>'.intval($usage['stamps']).' / '.intval($quota['stamps']).'</div></div>
				<div><div style="color:#6b7280;">Liens max/carte</div><div>'.intval($quota['links']).'</div></div>
			</div>
			<div style="margin:8px 0 16px;display:flex;gap:10px;flex-wrap:wrap;">'.$cta1.$cta2.'</div>';
			return $panel . $content;
		}
		return $content;
	});

	/* Guard: create digital card (pretty JSON errors + unlimited bypass) */
	add_action('plugins_loaded', function(){
		if (has_action('wp_ajax_dc_create_card', 'dc_create_card_handler')){
			remove_action('wp_ajax_dc_create_card', 'dc_create_card_handler');
			add_action('wp_ajax_dc_create_card', 'msp_guarded_dc_create_card_handler');
		}
	});
	function msp_guarded_dc_create_card_handler(){
		if (!is_user_logged_in()) wp_send_json_error(['title'=>'Non connecté','html'=>msp_quota_error_box('Non connecté','Veuillez vous connecter pour continuer.')], 403);
		$user_id = get_current_user_id();

		// Unlimited => bypass
		if (msp_user_has_unlimited($user_id)) {
			if (function_exists('dc_create_card_handler')) return dc_create_card_handler();
			wp_send_json_error(['title'=>'Erreur','html'=>msp_quota_error_box('Erreur','Handler manquant.')], 500);
		}

		$quota = msp_get_user_quotas($user_id);
		$usage = msp_get_user_usage($user_id);

		if ($usage['cards'] >= $quota['cards']){
			$actions = msp_build_upgrade_actions();
			$title = 'Quota de cartes atteint';
			$msg = 'Vous avez utilisé toutes vos cartes digitales disponibles pour votre plan actuel. Mettez à niveau votre plan pour créer plus de cartes.';
			wp_send_json_error([
				'code' => 'quota_cards',
				'title'=> $title,
				'html' => msp_quota_error_box($title, $msg, $actions)
			], 200);
		}

		// Limite de liens par carte
		$links = [];
		foreach (['dc_website','dc_linkedin','dc_instagram','dc_telegram','dc_whatsapp','dc_github','dc_facebook','dc_other'] as $fld){
			$val = isset($_POST[$fld]) ? trim((string)$_POST[$fld]) : '';
			if ($val !== '') $links[] = $val;
		}
		if (count($links) > (int)$quota['links']){
			$title = 'Trop de liens';
			$msg = 'Le nombre de liens dépasse la limite autorisée par votre plan. Veuillez réduire les liens ou mettre à niveau votre plan.';
			$actions = msp_build_upgrade_actions();
			wp_send_json_error([
				'code' => 'quota_links',
				'title'=> $title,
				'html' => msp_quota_error_box($title, $msg, $actions)
			], 200);
		}

		// OK → delegate
		if (function_exists('dc_create_card_handler')) return dc_create_card_handler();
		wp_send_json_error(['title'=>'Erreur','html'=>msp_quota_error_box('Erreur','Handler manquant.')], 500);
	}

	/* Guard: create AR targets (pretty JSON errors + unlimited bypass) */
	add_action('plugins_loaded', function(){
		if (has_action('wp_ajax_msp_create_ar_targets', 'msp_create_ar_targets_handler')){
			remove_action('wp_ajax_msp_create_ar_targets', 'msp_create_ar_targets_handler');
			add_action('wp_ajax_msp_create_ar_targets', 'msp_guarded_create_ar_targets_handler');
		}
	});
	function msp_guarded_create_ar_targets_handler(){
		if (!is_user_logged_in()) wp_send_json_error(['title'=>'Non connecté','html'=>msp_quota_error_box('Non connecté','Veuillez vous connecter pour continuer.')], 403);
		$user_id = get_current_user_id();

		// Unlimited => bypass
		if (msp_user_has_unlimited($user_id)) {
			if (function_exists('msp_create_ar_targets_handler')) return msp_create_ar_targets_handler();
			wp_send_json_error(['title'=>'Erreur','html'=>msp_quota_error_box('Erreur','Handler manquant.')], 500);
		}

		$quota = msp_get_user_quotas($user_id);
		$usage = msp_get_user_usage($user_id);

		if ($usage['stamps'] >= $quota['stamps']){
			$title = 'Quota AR atteint';
			$msg = 'Vous avez atteint le nombre maximal d’expériences AR pour votre plan. Mettez à niveau pour en créer davantage.';
			$actions = msp_build_upgrade_actions();
			wp_send_json_error([
				'code' => 'quota_ar',
				'title'=> $title,
				'html' => msp_quota_error_box($title, $msg, $actions)
			], 200);
		}

		if (function_exists('msp_create_ar_targets_handler')) return msp_create_ar_targets_handler();
		wp_send_json_error(['title'=>'Erreur','html'=>msp_quota_error_box('Erreur','Handler manquant.')], 500);
	}

	/* Upload limits for AR form (kept) */
	add_filter('wp_handle_upload_prefilter', function($file){
		if (empty($_POST['action']) || $_POST['action']!=='msp_create_ar_targets') return $file;
		$size = (int)($file['size'] ?? 0);
		$mime = strtolower((string)($file['type'] ?? ''));
		$video_ok  = in_array($mime, ['video/mp4'], true);
		$image_ok  = in_array($mime, ['image/jpeg','image/jpg','image/png'], true);
		$audio_ok  = in_array($mime, ['audio/mpeg','audio/mp3','audio/mpg','audio/x-mpeg'], true);
		if ($video_ok && $size > 25*1024*1024) { $file['error'] = 'La vidéo dépasse 25MB. Utilisez MP4/H.264 ≤25MB, ≤60s, ~720p, AAC.'; }
		if ($image_ok && $size >  2*1024*1024) { $file['error'] = 'L’image dépasse 2MB. Utilisez JPG/PNG ≤2MB, min 1024px sur le plus petit côté.'; }
		if ($audio_ok && $size > 10*1024*1024) { $file['error'] = 'L’audio dépasse 10MB. Utilisez MP3 ≤10MB.'; }
		return $file;
	});
}

add_action('add_meta_boxes_product', function(){
	add_meta_box('msp_lock_box','MSP: Verrou des options','msp_render_lock_box','product','side','default');
});

if (!function_exists('msp_render_lock_box')) {
	function msp_render_lock_box($post){
		$shapes  = (array) get_post_meta($post->ID,'_msp_locked_shapes',true);
		$sizes   = (array) get_post_meta($post->ID,'_msp_locked_sizes',true);
		$inks    = (array) get_post_meta($post->ID,'_msp_locked_inks',true);
		$mats    = (array) get_post_meta($post->ID,'_msp_locked_materials',true);
		wp_nonce_field('msp_lock_meta','msp_lock_meta');
		echo '<div style="font-size:12px;line-height:1.6">';
		echo '<strong>Formes du tampon</strong><br>';
		foreach (['circle'=>'Cercle','oval'=>'Ovale','square'=>'Carré','rectangle'=>'Rectangle'] as $k=>$lbl){
			echo '<label><input type="checkbox" name="msp_locked_shapes[]" value="'.esc_attr($k).'" '.checked(in_array($k,$shapes,true),true,false).'> Verrouiller '.$lbl.'</label><br>';
		}
		echo '<hr><strong>Tailles du tampon</strong><br>';
		foreach (['small'=>'Petit','medium'=>'Moyen','large'=>'Grand','xlarge'=>'Très grand'] as $k=>$lbl){
			echo '<label><input type="checkbox" name="msp_locked_sizes[]" value="'.esc_attr($k).'" '.checked(in_array($k,$sizes,true),true,false).'> Verrouiller '.$lbl.'</label><br>';
		}
		echo '<hr><strong>Encres</strong><br>';
		foreach (['black','green','blue','yellow','red','orange','phosphorGreen','thermal','invisibleBlue','invisibleRed','invisibleGreen'] as $k){
			echo '<label><input type="checkbox" name="msp_locked_inks[]" value="'.esc_attr($k).'" '.checked(in_array($k,$inks,true),true,false).'> Verrouiller '.$k.'</label><br>';
		}
		echo '<hr><strong>Matériaux carte physique</strong><br>';
		foreach (['bois','metal','pvc'] as $k){
			echo '<label><input type="checkbox" name="msp_locked_materials[]" value="'.esc_attr($k).'" '.checked(in_array($k,$mats,true),true,false).'> Verrouiller '.$k.'</label><br>';
		}
		echo '</div>';
	}
}
if (!function_exists('msp_save_lock_box_meta')) {
	function msp_save_lock_box_meta($post_id){
		if (!isset($_POST['msp_lock_meta']) || !wp_verify_nonce($_POST['msp_lock_meta'],'msp_lock_meta')) return;
		if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
		if (!current_user_can('edit_post', $post_id)) return; // ایمن‌تر از edit_product
		$sf = function($arr){ $arr=is_array($arr)?array_values(array_unique(array_map('sanitize_text_field',$arr))):[]; return $arr; };
		update_post_meta($post_id,'_msp_locked_shapes',     $sf($_POST['msp_locked_shapes']??[]));
		update_post_meta($post_id,'_msp_locked_sizes',      $sf($_POST['msp_locked_sizes']??[]));
		update_post_meta($post_id,'_msp_locked_inks',       $sf($_POST['msp_locked_inks']??[]));
		update_post_meta($post_id,'_msp_locked_materials',  $sf($_POST['msp_locked_materials']??[]));
	}
	add_action('save_post_product','msp_save_lock_box_meta');
}
add_action('wp_ajax_msp_get_product_availability_options','msp_get_product_availability_options');
add_action('wp_ajax_nopriv_msp_get_product_availability_options','msp_get_product_availability_options');
function msp_get_product_availability_options(){
	$pid = intval($_POST['product_id'] ?? 0);
	if (!$pid) wp_send_json_error('invalid',400);

	$all_shapes = ['circle','oval','square','rectangle'];
	$all_sizes  = ['small','medium','large','xlarge'];
	$all_inks   = ['black','green','blue','yellow','red','orange','phosphorGreen','thermal','invisibleBlue','invisibleRed','invisibleGreen'];
	$all_mats   = ['bois','metal','pvc'];

	$locked_shapes = (array) get_post_meta($pid,'_msp_locked_shapes',true);
	$locked_sizes  = (array) get_post_meta($pid,'_msp_locked_sizes',true);
	$locked_inks   = (array) get_post_meta($pid,'_msp_locked_inks',true);
	$locked_mats   = (array) get_post_meta($pid,'_msp_locked_materials',true);

	$allowed_shapes = array_values(array_diff($all_shapes, $locked_shapes));
	$allowed_sizes  = array_values(array_diff($all_sizes,  $locked_sizes));
	$allowed_inks   = array_values(array_diff($all_inks,   $locked_inks));
	$allowed_mats   = array_values(array_diff($all_mats,   $locked_mats));

	wp_send_json_success([
		'shapes'    => $allowed_shapes,
		'sizes'     => $allowed_sizes,
		'inks'      => $allowed_inks,
		'materials' => $allowed_mats
	]);
}

add_filter('woocommerce_loop_add_to_cart_link', function($button, $product) {
    if ($product && has_term('digital-card', 'product_cat', $product->get_id())) {
        $customize_url = home_url('/digital-arcard') . '?product_id=' . $product->get_id();
        return '<a href="' . esc_url($customize_url) . '" class="button customize-dc-btn" style="background:#2563eb;color:#fff;">Personalize</a>';
    }
    return $button;
}, 10, 2);

add_filter('woocommerce_single_product_summary', function() {
    global $product;
    if ($product && has_term('digital-card', 'product_cat', $product->get_id())) {
        $customize_url = home_url('/digital-arcard') . '?product_id=' . $product->get_id();
        echo '<a href="' . esc_url($customize_url) . '" class="button customize-dc-btn" style="background:#2563eb;color:#fff;width:100%;display:block;text-align:center;margin:16px 0 8px 0;font-weight:bold;font-size:1.1em">Personalize</a>';
        echo '<style>.single_add_to_cart_button {display:none!important;}</style>';
    }
}, 2);

add_action('template_redirect', function() {
    if (is_product()) {
        global $product;
        if (!$product) $product = wc_get_product(get_the_ID());
        if ($product && has_term('digital-card', 'product_cat', $product->get_id())) {
            $redirect_url = home_url('/digital-arcard') . '?product_id=' . $product->get_id();
            wp_redirect($redirect_url);
            exit;
        }
    }
});
