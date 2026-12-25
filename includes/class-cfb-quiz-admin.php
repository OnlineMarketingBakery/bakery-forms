<?php
/**
 * Quiz editor on the form edit screen.
 *
 * @package Custom_Form_Builder
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CFB_Quiz_Admin {

	private static $instance = null;

	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		// After the form builder has saved the fields.
		add_action( 'save_post_cfb_form', array( $this, 'save' ), 20, 1 );
	}

	public function add_meta_box() {
		add_meta_box( 'cfb_quiz', 'Quiz', array( $this, 'render' ), 'cfb_form', 'normal', 'default' );
	}

	public function enqueue() {
		$screen = get_current_screen();
		if ( ! $screen || $screen->post_type !== 'cfb_form' || $screen->base !== 'post' ) {
			return;
		}
		$id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		wp_enqueue_script( 'cfb-admin-quiz', BAKERY_FORMS_URL . 'assets/js/admin-quiz.js', array(), (string) filemtime( BAKERY_FORMS_PATH . 'assets/js/admin-quiz.js' ), true );
		wp_localize_script( 'cfb-admin-quiz', 'cfbQuizAdmin', array( 'quiz' => $id ? CFB_Quiz::get( $id ) : CFB_Quiz::defaults() ) );
	}

	public function render() {
		wp_nonce_field( 'cfb_quiz_save', 'cfb_quiz_nonce' );
		?>
		<style>
			#cfbq-editor label { display:block; font-weight:600; margin:8px 0 2px; }
			#cfbq-editor .cfbq-check { font-weight:400; }
			#cfbq-editor input[type=text], #cfbq-editor input[type=url], #cfbq-editor textarea { width:100%; }
			#cfbq-editor .cfbq-item { border:1px solid #c3c4c7; border-radius:4px; padding:10px 12px; margin:8px 0; background:#f6f7f7; }
			#cfbq-editor .cfbq-row { display:flex; gap:8px; align-items:flex-start; margin:4px 0; }
			#cfbq-editor .cfbq-row > * { flex:1; }
			#cfbq-editor .cfbq-row > .small { flex:0 0 150px; }
			#cfbq-editor .cfbq-row > button { flex:0 0 auto; }
			#cfbq-editor h4 { margin:18px 0 4px; font-size:14px; }
		</style>
		<div id="cfbq-editor"></div>
		<input type="hidden" name="cfb_quiz_json" id="cfb_quiz_json" value="" />
		<?php
	}

	public function save( $post_id ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST['cfb_quiz_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cfb_quiz_nonce'] ) ), 'cfb_quiz_save' ) || empty( $_POST['cfb_quiz_json'] ) ) {
			return;
		}
		$data = json_decode( wp_unslash( $_POST['cfb_quiz_json'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! is_array( $data ) ) {
			return;
		}
		$quiz = CFB_Quiz::sanitize( $data );
		update_post_meta( $post_id, CFB_Quiz::META, wp_slash( $quiz ) );

		// A quiz needs a lead gate: add name, e-mail and consent when the form has no fields yet.
		if ( $quiz['enabled'] && ! CFB_Form_Post_Type::get_form_fields( $post_id ) ) {
			CFB_Form_Post_Type::save_form_fields( $post_id, self::default_gate_fields() );
		}
	}

	public static function default_gate_fields() {
		$make = function ( $id, $type, $label, $name, $extra = array() ) {
			$types = CFB_Field_Types::get_builder_fields();
			return array_merge( $types[ $type ], array(
				'id'       => $id,
				'label'    => $label,
				'name'     => $name,
				'required' => true,
			), $extra );
		};
		return array(
			$make( 'field_1', 'text', 'Voornaam', 'voornaam' ),
			$make( 'field_2', 'email', 'E-mailadres', 'email' ),
			$make( 'field_3', 'checkbox', 'Toestemming', 'toestemming', array(
				'choices' => array(
					array( 'value' => 'ja', 'label' => 'Ja, mail mij mijn uitslag. Ik ga akkoord met de privacyverklaring.' ),
				),
			) ),
		);
	}
}
