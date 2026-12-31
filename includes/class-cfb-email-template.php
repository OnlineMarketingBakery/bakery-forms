<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Branded HTML email wrapper (table layout, inline styles for clients).
 */
class CFB_Email_Template {

	const COLOR_NAVY = '#162951';
	const COLOR_BRAND = '#2f86f5';
	const COLOR_SOFT = '#ecf4ff';
	const COLOR_MUTED = '#435780';
	const COLOR_ACCENT = '#0569d7';
	const FONT_FAMILY = "'Outfit', 'Helvetica Neue', Helvetica, Arial, sans-serif";

	public static function site_url(): string {
		$url = '';
		if ( function_exists( 'get_field' ) ) {
			$url = (string) get_field( 'next_frontend_url', 'option' );
			if ( $url === '' ) {
				$url = (string) get_field( 'next_frontend_url', 'omb-integrations' );
			}
		}
		$url = trim( $url );
		if ( $url !== '' ) {
			return untrailingslashit( $url );
		}
		return (string) apply_filters( 'cfb_email_site_url', home_url( '/' ) );
	}

	/**
	 * PNG preferred for Outlook; SVG fallback documented in filter default.
	 */
	public static function logo_url(): string {
		$default = get_stylesheet_directory_uri() . '/assets/images/logo.png';
		return (string) apply_filters( 'cfb_email_logo_url', $default );
	}

	public static function contact_email(): string {
		$email = '';
		if ( function_exists( 'get_field' ) ) {
			$email = (string) get_field( 'main_email', 'option' );
			if ( $email === '' ) {
				$email = (string) get_field( 'main_email', 'omb-contact-social' );
			}
		}
		$email = sanitize_email( $email );
		return $email !== '' ? $email : get_option( 'admin_email' );
	}

	/**
	 * Branded email header: white logo strip + soft blue accent row (Outlook-safe bgcolor).
	 */
	public static function header_band_html( string $site ): string {
		$logo = esc_url( self::logo_url() );

		$logo_row = '<tr><td align="center" bgcolor="#ffffff" style="padding:24px 32px;background-color:#ffffff;">'
			. '<a href="' . esc_url( $site ) . '" style="text-decoration:none;display:inline-block;">'
			. '<img src="' . $logo . '" width="180" height="48" alt="' . esc_attr( get_bloginfo( 'name' ) ) . '" style="display:block;border:0;outline:none;text-decoration:none;width:180px;height:auto;max-width:180px;">'
			. '</a></td></tr>';

		$accent_row = '<tr><td bgcolor="#ffffff" style="padding:0;background-color:#ffffff;font-size:0;line-height:0;">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">'
			. '<tr>'
			. '<td width="6%" bgcolor="#ffffff" style="background-color:#ffffff;font-size:0;line-height:0;">&nbsp;</td>'
			. '<td width="88%" bgcolor="' . self::COLOR_BRAND . '" style="height:5px;line-height:5px;font-size:0;background-color:' . self::COLOR_BRAND . ';background:linear-gradient(90deg,transparent 6%,rgba(47,134,245,0.95) 50%,transparent 94%);padding:0;mso-line-height-rule:exactly;">&nbsp;</td>'
			. '<td width="6%" bgcolor="#ffffff" style="background-color:#ffffff;font-size:0;line-height:0;">&nbsp;</td>'
			. '</tr></table></td></tr>';

		return $logo_row . $accent_row;
	}

	public static function normalize_lang( $lang ): string {
		return $lang === 'en' ? 'en' : 'nl';
	}

	/**
	 * @param array{title?: string, preheader?: string, body_html: string, lang?: string, cta?: array{label: string, url: string}|null, footer_note?: string} $args
	 */
	public static function wrap( array $args ): string {
		$title = isset( $args['title'] ) ? (string) $args['title'] : '';
		$preheader = isset( $args['preheader'] ) ? (string) $args['preheader'] : '';
		$body_html = isset( $args['body_html'] ) ? (string) $args['body_html'] : '';
		$cta = isset( $args['cta'] ) && is_array( $args['cta'] ) ? $args['cta'] : null;
		$footer_note = isset( $args['footer_note'] ) ? trim( (string) $args['footer_note'] ) : '';
		$html_lang = isset( $args['lang'] ) ? self::normalize_lang( $args['lang'] ) : 'nl';
		$site = esc_url( self::site_url() );
		$year = (int) gmdate( 'Y' );
		$font = self::FONT_FAMILY;
		$cta_html = '';
		if ( $cta && ! empty( $cta['label'] ) && ! empty( $cta['url'] ) ) {
			$cta_html = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:36px auto 0 auto;">'
				. '<tr><td align="center" bgcolor="' . self::COLOR_BRAND . '" style="background-color:' . self::COLOR_BRAND . ';border-radius:24px;box-shadow:0 6px 20px rgba(47,134,245,0.54);">'
				. '<a href="' . esc_url( $cta['url'] ) . '" class="email-cta" style="display:inline-block;height:48px;line-height:48px;padding:0 20px;font-family:' . $font . ';font-size:16px;font-weight:400;color:#ffffff;text-decoration:none;border-radius:24px;">'
				. esc_html( (string) $cta['label'] )
				. '</a></td></tr></table>';
		}
		$preheader_block = $preheader !== ''
			? '<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">' . esc_html( $preheader ) . '</div>'
			: '';
		$footer_note_html = $footer_note !== ''
			? '<p style="margin:12px 0 0 0;font-size:inherit;line-height:1.5;color:rgba(255,255,255,0.75);">' . esc_html( $footer_note ) . '</p>'
			: '';

		$responsive_css = '<style type="text/css">'
			. 'a.email-cta:hover{background-color:' . self::COLOR_ACCENT . ' !important;}'
			. '@media only screen and (max-width:600px){'
			. '.email-body{padding:32px 20px 28px 20px !important;}'
			. '.email-footer{padding:20px 20px !important;font-size:13px !important;}'
			. '.email-h1{font-size:24px !important;}'
			. '.email-cta{height:44px !important;line-height:44px !important;padding:0 18px !important;font-size:15px !important;}'
			. '}'
			. '@media only screen and (min-width:601px){'
			. '.email-footer{font-size:16px !important;}'
			. '}'
			. '</style>';

		return '<!DOCTYPE html><html lang="' . esc_attr( $html_lang ) . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
			. '<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600&display=swap" rel="stylesheet">'
			. '<title>' . esc_html( $title ) . '</title>'
			. $responsive_css
			. '</head><body style="margin:0;padding:0;background-color:' . self::COLOR_SOFT . ';">'
			. '<!-- cfb-email:4 -->'
			. $preheader_block
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . self::COLOR_SOFT . '" style="background-color:' . self::COLOR_SOFT . ';">'
			. '<tr><td align="center" bgcolor="' . self::COLOR_SOFT . '" style="padding:24px 12px;background-color:' . self::COLOR_SOFT . ';">'
			. '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="max-width:600px;width:100%;background-color:#ffffff;border:1px solid #d9e8fc;">'
			. self::header_band_html( $site )
			. '<tr><td class="email-body" bgcolor="#ffffff" style="padding:40px 32px 36px 32px;font-family:' . $font . ';color:' . self::COLOR_NAVY . ';background-color:#ffffff;">'
			. ( $title !== '' ? '<h1 class="email-h1" style="margin:0 0 20px 0;font-size:28px;line-height:1.25;font-weight:600;color:' . self::COLOR_NAVY . ';">' . esc_html( $title ) . '</h1>' : '' )
			. '<div style="font-size:16px;line-height:1.6;color:' . self::COLOR_MUTED . ';">' . $body_html . '</div>'
			. $cta_html
			. '</td></tr>'
			. '<tr><td class="email-footer" bgcolor="' . self::COLOR_NAVY . '" style="background-color:' . self::COLOR_NAVY . ';padding:24px 32px;text-align:center;font-family:' . $font . ';font-size:13px;line-height:1.5;color:#ffffff;">'
			. '<p style="margin:0 0 8px 0;"><a href="' . $site . '" style="color:#ffffff;text-decoration:none;font-weight:600;">' . esc_html( get_bloginfo( 'name' ) ) . '</a></p>'
			. '<p style="margin:0 0 8px 0;"><a href="mailto:' . esc_attr( self::contact_email() ) . '" style="color:' . self::COLOR_BRAND . ';text-decoration:none;">' . esc_html( self::contact_email() ) . '</a></p>'
			. '<p style="margin:0;color:rgba(255,255,255,0.85);">&copy; ' . $year . ' ' . esc_html( get_bloginfo( 'name' ) ) . '</p>'
			. $footer_note_html
			. '</td></tr></table></td></tr></table></body></html>';
	}

	public static function admin_notification_html( string $form_title, string $entry_table_html, string $lang = 'nl', string $admin_url = '' ): string {
		$is_en = self::normalize_lang( $lang ) === 'en';
		$title = $is_en ? 'New request' : 'Nieuwe aanvraag';
		$intro = $is_en
			? sprintf( 'A new request came in for <strong style="color:' . self::COLOR_NAVY . ';">%s</strong>.', esc_html( $form_title ) )
			: sprintf( 'Er is een nieuwe aanvraag binnengekomen voor <strong style="color:' . self::COLOR_NAVY . ';">%s</strong>.', esc_html( $form_title ) );
		$wrap_args = array(
			'title' => $title,
			'lang' => $lang,
			'preheader' => $is_en ? 'New form submission' : 'Nieuwe formulierinzending',
			'body_html' => '<p style="margin:0 0 20px 0;">' . $intro . '</p>' . $entry_table_html,
			'footer_note' => $is_en ? 'You can manage submissions in WordPress.' : 'Je kunt inzendingen beheren in WordPress.',
		);
		if ( $admin_url !== '' ) {
			$wrap_args['cta'] = array(
				'label' => $is_en ? 'View submission' : 'Bekijk inzending',
				'url' => $admin_url,
			);
		}
		return self::wrap( $wrap_args );
	}

	public static function confirmation_html( string $lang, array $replacements = array() ): string {
		$is_en = self::normalize_lang( $lang ) === 'en';
		$site = self::site_url();
		$site_name = get_bloginfo( 'name' );
		$first = isset( $replacements['first_name'] ) ? trim( (string) $replacements['first_name'] ) : '';
		$greet = $first !== '' ? ( $is_en ? 'Hi ' . esc_html( $first ) . ',' : 'Hoi ' . esc_html( $first ) . ',' ) : ( $is_en ? 'Hi,' : 'Hoi,' );
		$body = $is_en
			? '<p style="margin:0 0 20px 0;">' . $greet . '</p>'
				. '<p style="margin:0 0 20px 0;">Thanks for your message, it has been received.</p>'
				. '<p style="margin:0;">We will get back to you as soon as possible.</p>'
			: '<p style="margin:0 0 20px 0;">' . $greet . '</p>'
				. '<p style="margin:0 0 20px 0;">Bedankt voor je bericht, we hebben het in goede orde ontvangen.</p>'
				. '<p style="margin:0;">We nemen zo snel mogelijk contact met je op.</p>';
		$cta_label = $is_en ? 'Visit our website' : 'Bezoek onze website';
		$cta_url = $site;
		if ( ! empty( $replacements['cta_url'] ) ) {
			$cta_url = (string) $replacements['cta_url'];
		}
		return self::wrap(
			array(
				'title' => $is_en ? 'Thank you!' : 'Bedankt!',
				'lang' => $lang,
				'preheader' => $is_en ? 'Your message has been received' : 'Je bericht is ontvangen',
				'body_html' => $body,
				'footer_note' => $is_en
					? 'You received this email because you submitted a form on ' . $site_name . '.'
					: 'Je ontving deze e-mail omdat je een formulier op ' . $site_name . ' hebt ingevuld.',
				'cta' => array(
					'label' => $cta_label,
					'url' => $cta_url,
				),
			)
		);
	}

	public static function mail_headers(): array {
		$from_email = (string) apply_filters( 'cfb_email_from_address', get_option( 'admin_email' ) );
		$from_name = (string) apply_filters( 'cfb_email_from_name', get_bloginfo( 'name' ) );
		return array(
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . $from_name . ' <' . $from_email . '>',
			'Reply-To: ' . self::contact_email(),
		);
	}

	/**
	 * Find submitter email from entry data (email field type or name "email").
	 *
	 * @param int $form_id
	 * @param array $entry_data
	 */
	public static function find_submitter_email( $form_id, $entry_data ): string {
		if ( ! is_array( $entry_data ) || ! class_exists( 'CFB_Form_Post_Type' ) ) {
			return '';
		}
		$fields = CFB_Form_Post_Type::get_form_fields( $form_id );
		$flat = CFB_Form_Post_Type::get_flattened_fields( $fields );
		foreach ( $flat as $field ) {
			$id = isset( $field['id'] ) ? (string) $field['id'] : '';
			$name = isset( $field['name'] ) ? (string) $field['name'] : '';
			$type = isset( $field['type'] ) ? (string) $field['type'] : '';
			if ( $id === '' ) {
				continue;
			}
			if ( $type === 'email' || $name === 'email' ) {
				$val = isset( $entry_data[ $id ] ) ? trim( (string) $entry_data[ $id ] ) : '';
				if ( is_email( $val ) ) {
					return $val;
				}
			}
		}
		foreach ( $entry_data as $val ) {
			$val = trim( is_string( $val ) ? $val : '' );
			if ( is_email( $val ) ) {
				return $val;
			}
		}
		return '';
	}

	/**
	 * @param int $form_id
	 * @param array $entry_data
	 * @param string $name Field name slug (e.g. first_name).
	 */
	public static function find_entry_value_by_name( $form_id, $entry_data, $name ): string {
		if ( ! is_array( $entry_data ) || $name === '' || ! class_exists( 'CFB_Form_Post_Type' ) ) {
			return '';
		}
		$fields = CFB_Form_Post_Type::get_form_fields( $form_id );
		$flat = CFB_Form_Post_Type::get_flattened_fields( $fields );
		foreach ( $flat as $field ) {
			$fid = isset( $field['id'] ) ? (string) $field['id'] : '';
			$fname = isset( $field['name'] ) ? (string) $field['name'] : '';
			if ( $fid !== '' && $fname === $name && isset( $entry_data[ $fid ] ) ) {
				return trim( (string) $entry_data[ $fid ] );
			}
		}
		return '';
	}
}
