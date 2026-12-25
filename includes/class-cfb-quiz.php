<?php
/**
 * Quizzes on top of a Bakery Forms form.
 *
 * Two modes:
 *  - score:   every answer has points, the total (as %) picks an outcome (e.g. a "leak test").
 *  - profile: every answer points to a profile, the most chosen profile wins (e.g. a "type quiz").
 *
 * The form's own fields are the lead gate, so entries, notifications and hooks keep working.
 * Scoring happens on the server; outcomes are not in the page source before submitting.
 *
 * @package Custom_Form_Builder
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CFB_Quiz {

	const META = '_cfb_quiz';

	private static $instance = null;

	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_cfb_quiz_submit', array( $this, 'ajax_submit' ) );
		add_action( 'wp_ajax_nopriv_cfb_quiz_submit', array( $this, 'ajax_submit' ) );
	}

	/** Default texts (Dutch); every one of them can be changed per quiz. */
	public static function defaults() {
		return array(
			'enabled'        => false,
			'mode'           => 'score',
			'intro_kicker'   => '',
			'intro_title'    => '',
			'intro_text'     => '',
			'start_label'    => 'Start de quiz',
			'progress_label' => 'Vraag {current} van {total}',
			'back_label'     => 'Vorige vraag',
			'next_label'     => 'Verder',
			'gate_title'     => 'Je uitslag is klaar',
			'gate_text'      => 'Laat weten waar we je uitslag naartoe mogen sturen. Je ziet hem meteen hierna op je scherm.',
			'gate_button'    => 'Bekijk mijn uitslag',
			'result_kicker'  => 'Jouw uitslag',
			'show_breakdown' => true,
			'mail_result'    => true,
			'mail_subject'   => 'Jouw uitslag: {result}',
			'mail_intro'     => 'Bedankt voor het invullen. Hieronder vind je jouw uitslag.',
			'questions'      => array(),
			'outcomes'       => array(),
		);
	}

	public static function get( $form_id ) {
		$saved = get_post_meta( $form_id, self::META, true );
		return is_array( $saved ) ? array_merge( self::defaults(), $saved ) : self::defaults();
	}

	public static function is_enabled( $form_id ) {
		$quiz = self::get( $form_id );
		return ! empty( $quiz['enabled'] ) && ! empty( $quiz['questions'] ) && ! empty( $quiz['outcomes'] );
	}

	/** Clean data coming from the admin editor. */
	public static function sanitize( $in ) {
		$out = self::defaults();
		if ( ! is_array( $in ) ) {
			return $out;
		}
		$out['enabled']        = ! empty( $in['enabled'] );
		$out['mode']           = isset( $in['mode'] ) && $in['mode'] === 'profile' ? 'profile' : 'score';
		$out['show_breakdown'] = ! empty( $in['show_breakdown'] );
		$out['mail_result']    = ! empty( $in['mail_result'] );
		foreach ( array( 'intro_kicker', 'intro_title', 'start_label', 'progress_label', 'back_label', 'next_label', 'gate_title', 'gate_button', 'result_kicker', 'mail_subject' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$out[ $k ] = sanitize_text_field( $in[ $k ] );
			}
		}
		foreach ( array( 'intro_text', 'gate_text', 'mail_intro' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$out[ $k ] = wp_kses_post( $in[ $k ] );
			}
		}
		foreach ( (array) ( $in['questions'] ?? array() ) as $q ) {
			$answers = array();
			foreach ( (array) ( $q['answers'] ?? array() ) as $a ) {
				$label = sanitize_text_field( $a['label'] ?? '' );
				if ( $label === '' ) {
					continue;
				}
				$answers[] = array(
					'label'    => $label,
					'points'   => (float) ( $a['points'] ?? 0 ),
					'outcome'  => sanitize_key( $a['outcome'] ?? '' ),
					'feedback' => sanitize_textarea_field( $a['feedback'] ?? '' ),
				);
			}
			$text = sanitize_text_field( $q['text'] ?? '' );
			if ( $text === '' || empty( $answers ) ) {
				continue;
			}
			$out['questions'][] = array(
				'text'    => $text,
				'hint'    => sanitize_text_field( $q['hint'] ?? '' ),
				'type'    => isset( $q['type'] ) && $q['type'] === 'multi' ? 'multi' : 'single',
				'answers' => $answers,
			);
		}
		foreach ( (array) ( $in['outcomes'] ?? array() ) as $i => $o ) {
			$title = sanitize_text_field( $o['title'] ?? '' );
			if ( $title === '' ) {
				continue;
			}
			$key              = sanitize_key( $o['key'] ?? '' );
			$out['outcomes'][] = array(
				'key'       => $key !== '' ? $key : 'r' . ( $i + 1 ),
				'title'     => $title,
				'min'       => max( 0, min( 100, (int) ( $o['min'] ?? 0 ) ) ),
				'text'      => wp_kses_post( $o['text'] ?? '' ),
				'cta_label' => sanitize_text_field( $o['cta_label'] ?? '' ),
				'cta_url'   => esc_url_raw( $o['cta_url'] ?? '' ),
			);
		}
		return $out;
	}

	/**
	 * Score a set of answers.
	 *
	 * @param array $quiz    Quiz config.
	 * @param array $answers Question index => answer index or list of answer indexes.
	 * @return array|WP_Error
	 */
	public static function evaluate( $quiz, $answers ) {
		$total  = 0.0;
		$max    = 0.0;
		$counts = array();
		$rows   = array();
		foreach ( $quiz['outcomes'] as $o ) {
			$counts[ $o['key'] ] = 0;
		}
		foreach ( $quiz['questions'] as $qi => $q ) {
			$given  = isset( $answers[ $qi ] ) ? (array) $answers[ $qi ] : array();
			$picked = array();
			foreach ( $given as $ai ) {
				if ( is_numeric( $ai ) && isset( $q['answers'][ (int) $ai ] ) ) {
					$picked[ (int) $ai ] = $q['answers'][ (int) $ai ];
				}
			}
			if ( $q['type'] === 'single' ) {
				if ( count( $picked ) !== 1 ) {
					return new WP_Error( 'cfb_quiz_incomplete', 'Beantwoord eerst alle vragen.' );
				}
				$q_max = max( array_column( $q['answers'], 'points' ) );
			} else {
				$q_max = array_sum( array_filter( array_column( $q['answers'], 'points' ), function ( $p ) {
					return $p > 0;
				} ) );
			}
			$q_score = array_sum( array_column( $picked, 'points' ) );
			foreach ( $picked as $a ) {
				if ( isset( $counts[ $a['outcome'] ] ) ) {
					$counts[ $a['outcome'] ]++;
				}
			}
			$total += $q_score;
			$max   += $q_max;
			$rows[] = array(
				'question' => $q['text'],
				'answer'   => implode( ', ', array_column( $picked, 'label' ) ),
				'feedback' => implode( ' ', array_filter( array_column( $picked, 'feedback' ) ) ),
				'ratio'    => $q_max > 0 ? $q_score / $q_max : 1,
			);
		}
		$percent = $max > 0 ? (int) round( max( 0, $total ) / $max * 100 ) : 0;

		if ( $quiz['mode'] === 'profile' ) {
			// Highest count wins; a tie goes to the profile listed first.
			$winner = $quiz['outcomes'][0];
			foreach ( $quiz['outcomes'] as $o ) {
				if ( $counts[ $o['key'] ] > $counts[ $winner['key'] ] ) {
					$winner = $o;
				}
			}
		} else {
			$winner = null;
			foreach ( $quiz['outcomes'] as $o ) {
				if ( $percent >= $o['min'] && ( $winner === null || $o['min'] >= $winner['min'] ) ) {
					$winner = $o;
				}
			}
			$winner = $winner ?? $quiz['outcomes'][0];
			// Weakest answers first: that is where the visitor has the most to gain.
			usort( $rows, function ( $a, $b ) {
				return $a['ratio'] <=> $b['ratio'];
			} );
		}

		return array(
			'outcome' => $winner,
			'score'   => $total,
			'max'     => $max,
			'percent' => $percent,
			'counts'  => $counts,
			'rows'    => $rows,
		);
	}

	public function render( $form_id ) {
		$quiz   = self::get( $form_id );
		$fields = CFB_Form_Post_Type::get_flattened_fields( CFB_Form_Post_Type::get_form_fields( $form_id ) );
		$raw    = CFB_Form_Post_Type::get_form_fields( $form_id );
		$total  = count( $quiz['questions'] );
		$this->enqueue();
		ob_start();
		?>
		<div class="cfbq" data-form-id="<?php echo (int) $form_id; ?>" data-total="<?php echo (int) $total; ?>" data-progress="<?php echo esc_attr( $quiz['progress_label'] ); ?>">
			<div class="cfbq-intro cfbq-screen is-active">
				<?php if ( $quiz['intro_kicker'] ) : ?><p class="cfbq-kicker"><?php echo esc_html( $quiz['intro_kicker'] ); ?></p><?php endif; ?>
				<?php if ( $quiz['intro_title'] ) : ?><h2 class="cfbq-title"><?php echo esc_html( $quiz['intro_title'] ); ?></h2><?php endif; ?>
				<?php echo wp_kses_post( wpautop( $quiz['intro_text'] ) ); ?>
				<button type="button" class="cfbq-btn cfbq-start"><?php echo esc_html( $quiz['start_label'] ); ?></button>
			</div>
			<form class="cfbq-form" novalidate>
				<div class="cfbq-progress" hidden>
					<div class="cfbq-bar" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo (int) $total; ?>" aria-valuenow="0"><span></span></div>
					<p class="cfbq-count" aria-live="polite"></p>
				</div>
				<?php foreach ( $quiz['questions'] as $qi => $q ) : ?>
					<fieldset class="cfbq-screen cfbq-question" data-type="<?php echo esc_attr( $q['type'] ); ?>">
						<legend tabindex="-1"><?php echo esc_html( $q['text'] ); ?></legend>
						<?php if ( $q['hint'] ) : ?><p class="cfbq-hint"><?php echo esc_html( $q['hint'] ); ?></p><?php endif; ?>
						<div class="cfbq-answers">
							<?php foreach ( $q['answers'] as $ai => $a ) : ?>
								<label class="cfbq-answer">
									<input type="<?php echo $q['type'] === 'multi' ? 'checkbox' : 'radio'; ?>" name="cfb_quiz[<?php echo (int) $qi; ?>]<?php echo $q['type'] === 'multi' ? '[]' : ''; ?>" value="<?php echo (int) $ai; ?>" />
									<span><?php echo esc_html( $a['label'] ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>
						<?php if ( $q['type'] === 'multi' ) : ?><button type="button" class="cfbq-btn cfbq-next"><?php echo esc_html( $quiz['next_label'] ); ?></button><?php endif; ?>
					</fieldset>
				<?php endforeach; ?>
				<div class="cfbq-screen cfbq-gate">
					<h3 class="cfbq-title" tabindex="-1"><?php echo esc_html( $quiz['gate_title'] ); ?></h3>
					<?php echo wp_kses_post( wpautop( $quiz['gate_text'] ) ); ?>
					<div class="cfb-form">
						<ul class="cfb-form-fields">
							<?php
							foreach ( $fields as $field ) {
								if ( ! empty( $raw ) && ! in_array( $field['type'] ?? '', array( 'row_break', 'page_break' ), true ) ) {
									echo CFB_Frontend::instance()->render_field( $field, 0, $fields ); // phpcs:ignore WordPress.Security.EscapeOutput
								}
							}
							?>
						</ul>
					</div>
					<p class="cfbq-hp" aria-hidden="true"><label>Laat dit leeg <input type="text" name="cfbq_hp" tabindex="-1" autocomplete="off" /></label></p>
					<button type="submit" class="cfbq-btn cfbq-submit"><?php echo esc_html( $quiz['gate_button'] ); ?></button>
				</div>
				<button type="button" class="cfbq-back" hidden><?php echo esc_html( $quiz['back_label'] ); ?></button>
				<p class="cfbq-error" role="alert" hidden></p>
			</form>
			<div class="cfbq-screen cfbq-result" tabindex="-1"></div>
		</div>
		<?php
		return ob_get_clean();
	}

	public function enqueue() {
		wp_enqueue_style( 'cfb-quiz', BAKERY_FORMS_URL . 'assets/css/quiz.css', array( 'cfb-frontend' ), (string) filemtime( BAKERY_FORMS_PATH . 'assets/css/quiz.css' ) );
		wp_enqueue_script( 'cfb-quiz', BAKERY_FORMS_URL . 'assets/js/quiz.js', array(), (string) filemtime( BAKERY_FORMS_PATH . 'assets/js/quiz.js' ), true );
		wp_localize_script( 'cfb-quiz', 'cfbQuiz', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'cfb_submit' ),
			'error'   => 'Er ging iets mis. Probeer het nog eens.',
			'missing' => 'Vul de verplichte velden in.',
		) );
	}

	/** Result block, used on screen and (with inline styles) in the mail. */
	public static function result_html( $quiz, $result, $for_mail = false ) {
		$o    = $result['outcome'];
		$html = '';
		if ( ! $for_mail ) {
			$html .= '<p class="cfbq-kicker">' . esc_html( $quiz['result_kicker'] ) . '</p>';
		}
		$html .= '<h2 class="cfbq-title">' . esc_html( $o['title'] ) . '</h2>';
		if ( $quiz['mode'] === 'score' ) {
			$html .= '<p class="cfbq-score"><strong>' . (int) $result['percent'] . '%</strong> <span>(' . esc_html( (float) $result['score'] ) . ' van ' . esc_html( (float) $result['max'] ) . ' punten)</span></p>';
		}
		$html .= '<div class="cfbq-text">' . wp_kses_post( wpautop( $o['text'] ) ) . '</div>';
		if ( $quiz['mode'] === 'profile' ) {
			$sum = max( 1, array_sum( $result['counts'] ) );
			$html .= '<ul class="cfbq-profiles">';
			foreach ( $quiz['outcomes'] as $p ) {
				$pct   = (int) round( $result['counts'][ $p['key'] ] / $sum * 100 );
				$html .= '<li><span>' . esc_html( $p['title'] ) . '</span> <b>' . $pct . '%</b>';
				if ( ! $for_mail ) {
					$html .= '<i style="width:' . $pct . '%"></i>';
				}
				$html .= '</li>';
			}
			$html .= '</ul>';
		}
		if ( ! empty( $quiz['show_breakdown'] ) ) {
			$items = '';
			foreach ( $result['rows'] as $row ) {
				if ( $row['feedback'] === '' ) {
					continue;
				}
				$items .= '<li><p class="cfbq-q">' . esc_html( $row['question'] ) . '</p><p class="cfbq-a">' . esc_html( $row['answer'] ) . '</p><p>' . esc_html( $row['feedback'] ) . '</p></li>';
			}
			if ( $items !== '' ) {
				$html .= '<ol class="cfbq-breakdown">' . $items . '</ol>';
			}
		}
		if ( $o['cta_label'] && $o['cta_url'] ) {
			$style = $for_mail ? ' style="display:inline-block;padding:12px 20px;background:#222;color:#fff;text-decoration:none;border-radius:6px"' : ' class="cfbq-btn"';
			$html .= '<p><a' . $style . ' href="' . esc_url( $o['cta_url'] ) . '">' . esc_html( $o['cta_label'] ) . '</a></p>';
		}
		return $html;
	}

	public function ajax_submit() {
		check_ajax_referer( 'cfb_submit', 'nonce' );
		$form_id = isset( $_POST['form_id'] ) ? (int) $_POST['form_id'] : 0;
		if ( ! $form_id || get_post_status( $form_id ) !== 'publish' || ! self::is_enabled( $form_id ) ) {
			wp_send_json_error( array( 'message' => 'Deze quiz bestaat niet.' ) );
		}
		if ( ! empty( $_POST['cfbq_hp'] ) ) {
			wp_send_json_error( array( 'message' => 'Versturen niet gelukt.' ) );
		}
		// The result is mailed to the address that was typed in, so limit how often one visitor can submit.
		$ip_key = 'cfbq_' . md5( ( $_SERVER['REMOTE_ADDR'] ?? '' ) . wp_salt() );
		$hits   = (int) get_transient( $ip_key );
		if ( $hits >= (int) apply_filters( 'cfb_quiz_rate_limit', 8 ) ) {
			wp_send_json_error( array( 'message' => 'Te vaak geprobeerd. Wacht even en probeer het opnieuw.' ) );
		}
		set_transient( $ip_key, $hits + 1, 10 * MINUTE_IN_SECONDS );

		$quiz    = self::get( $form_id );
		$answers = isset( $_POST['cfb_quiz'] ) && is_array( $_POST['cfb_quiz'] ) ? wp_unslash( $_POST['cfb_quiz'] ) : array();
		$result  = self::evaluate( $quiz, $answers );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$lead  = array();
		$add   = function ( $data ) use ( $quiz, $result, &$lead ) {
			$lead             = $data;
			$data['Uitslag']  = $result['outcome']['title'];
			if ( $quiz['mode'] === 'score' ) {
				$data['Score'] = $result['percent'] . '%';
			}
			foreach ( $result['rows'] as $row ) {
				$data[ $row['question'] ] = $row['answer'];
			}
			return $data;
		};
		add_filter( 'cfb_entry_data_before_save', $add );
		$raw     = isset( $_POST['cfb'] ) && is_array( $_POST['cfb'] ) ? wp_unslash( $_POST['cfb'] ) : array();
		$visible = isset( $_POST['cfb_visible_fields'] ) ? array_filter( explode( ',', sanitize_text_field( wp_unslash( $_POST['cfb_visible_fields'] ) ) ) ) : array();
		$done    = CFB_Frontend::instance()->process_form_submission( $form_id, $raw, $visible, array() );
		remove_filter( 'cfb_entry_data_before_save', $add );
		if ( is_wp_error( $done ) ) {
			wp_send_json_error( array( 'message' => $done->get_error_message() ) );
		}

		$email = '';
		foreach ( CFB_Form_Post_Type::get_flattened_fields( CFB_Form_Post_Type::get_form_fields( $form_id ) ) as $f ) {
			if ( ( $f['type'] ?? '' ) === 'email' && ! empty( $lead[ $f['id'] ] ) && is_email( $lead[ $f['id'] ] ) ) {
				$email = $lead[ $f['id'] ];
				break;
			}
		}
		$mailed = false;
		if ( $quiz['mail_result'] && $email ) {
			$subject = str_replace( '{result}', $result['outcome']['title'], $quiz['mail_subject'] );
			$body    = wp_kses_post( wpautop( $quiz['mail_intro'] ) ) . self::result_html( $quiz, $result, true );
			$mailed  = wp_mail( $email, wp_specialchars_decode( $subject, ENT_QUOTES ), $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
		}

		do_action( 'cfb_quiz_completed', $form_id, $result, $lead );

		wp_send_json_success( array(
			'html'     => self::result_html( $quiz, $result ),
			'result'   => $result['outcome']['key'],
			'percent'  => $result['percent'],
			'mailed'   => $mailed,
			'redirect' => $done['redirect_url'],
		) );
	}
}
