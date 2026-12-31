<?php
/**
 * Form entries storage (custom table or post type).
 *
 * @package Custom_Form_Builder
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CFB_Entries {

	private static $instance = null;
	const POST_TYPE = 'cfb_entry';

	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'admin_menu', array( $this, 'add_entries_menu' ) );
		add_action( 'admin_init', array( $this, 'handle_delete_entry' ) );
		add_action( 'admin_init', array( $this, 'handle_bulk_delete_entries' ) );
		add_action( 'admin_init', array( $this, 'handle_toggle_read' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_entry_data_meta_box' ) );
		add_action( 'admin_head', array( $this, 'hide_add_new_on_entries_list' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_entries_page_assets' ) );
		add_action( 'wp_ajax_cfb_get_entry_modal', array( $this, 'ajax_get_entry_modal' ) );
		add_action( 'admin_post_cfb_export_entries', array( $this, 'handle_export_entries' ) );
	}

	public function register_post_type() {
		register_post_type( self::POST_TYPE, array(
			'labels'             => array(
				'name'               => _x( 'Form Entries', 'post type general name', 'bakery-forms' ),
				'singular_name'      => _x( 'Entry', 'post type singular name', 'bakery-forms' ),
				'menu_name'          => _x( 'Entries', 'admin menu', 'bakery-forms' ),
				'view_item'          => __( 'View Entry', 'bakery-forms' ),
				'search_items'       => __( 'Search Entries', 'bakery-forms' ),
				'not_found'          => __( 'No entries found.', 'bakery-forms' ),
			),
			'public'             => false,
			'show_ui'            => true,
			'show_in_menu'       => false,
			'capability_type'    => 'post',
			'map_meta_cap'       => true,
			'hierarchical'       => false,
			'supports'           => array( 'title' ),
			'has_archive'        => false,
			'rewrite'            => false,
			'query_var'          => false,
		) );
	}

	/**
	 * Hide "Add Post" / "Add New" button on the Form Entries list (entries are created only by form submission).
	 */
	public function hide_add_new_on_entries_list() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && $screen->id === 'edit-' . self::POST_TYPE ) {
			echo '<style>.edit-' . esc_attr( self::POST_TYPE ) . ' .page-title-action { display: none !important; }</style>';
		}
	}

	/**
	 * Add Entries as a submenu under Form Builder (lists forms; each form shows its submissions).
	 */
	public function add_entries_menu() {
		if ( ! class_exists( 'CFB_Form_Post_Type' ) ) {
			return;
		}
		add_submenu_page(
			'edit.php?post_type=' . CFB_Form_Post_Type::POST_TYPE,
			_x( 'Entries', 'admin menu', 'bakery-forms' ),
			_x( 'Entries', 'admin menu', 'bakery-forms' ),
			'edit_posts',
			'cfb-entries',
			array( $this, 'render_entries_page' )
		);
	}

	/**
	 * Handle delete entry request (admin only). Redirects back to form entries list.
	 */
	public function handle_delete_entry() {
		if ( ! isset( $_GET['page'] ) || $_GET['page'] !== 'cfb-entries' || ! isset( $_GET['action'] ) || $_GET['action'] !== 'delete_entry' ) {
			return;
		}
		$entry_id = isset( $_GET['entry_id'] ) ? (int) $_GET['entry_id'] : 0;
		$form_id  = isset( $_GET['form_id'] ) ? (int) $_GET['form_id'] : 0;
		if ( $entry_id <= 0 || $form_id <= 0 ) {
			return;
		}
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'cfb_delete_entry_' . $entry_id ) ) {
			return;
		}
		if ( ! current_user_can( 'delete_post', $entry_id ) ) {
			return;
		}
		$entry = get_post( $entry_id );
		if ( ! $entry || $entry->post_type !== self::POST_TYPE ) {
			return;
		}
		wp_delete_post( $entry_id, true );
		$redirect = add_query_arg( array( 'page' => 'cfb-entries', 'form_id' => $form_id, 'deleted' => 1 ), admin_url( 'admin.php' ) );
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * AJAX: return HTML for entry modal (read-only field list).
	 */
	public function ajax_get_entry_modal() {
		$entry_id = isset( $_POST['entry_id'] ) ? (int) $_POST['entry_id'] : 0;
		if ( $entry_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid entry.', 'bakery-forms' ) ) );
		}
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'bakery-forms' ) ) );
		}
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'cfb_entry_modal' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'bakery-forms' ) ) );
		}
		$html = self::get_entry_data_html( $entry_id );
		if ( $html === '' ) {
			wp_send_json_error( array( 'message' => __( 'Entry not found or no data.', 'bakery-forms' ) ) );
		}
		update_post_meta( $entry_id, '_cfb_read', '1' );
		wp_send_json_success( array( 'html' => $html ) );
	}

	/**
	 * Get a human-readable display label for a field (for entry details).
	 * Prefers label, then custom name, then a humanized id (e.g. field_9 → Field 9).
	 *
	 * @param array  $field Field config (id, label, name, type, ...).
	 * @param string $id    Field id (key in entry data).
	 * @return string
	 */
	public static function get_field_display_label( $field, $id ) {
		$label = isset( $field['label'] ) ? trim( (string) $field['label'] ) : '';
		if ( $label !== '' ) {
			return $label;
		}
		$name = isset( $field['name'] ) ? trim( (string) $field['name'] ) : '';
		if ( $name !== '' && $name !== $id ) {
			// Use custom field name; make it a bit more readable (underscores to spaces, capitalize)
			return ucfirst( str_replace( '_', ' ', $name ) );
		}
		// Humanize id: field_9 → Field 9, field_14 → Field 14
		if ( preg_match( '/^field[_-]?(\d+)$/i', $id, $m ) ) {
			return sprintf( __( 'Field %s', 'bakery-forms' ), $m[1] );
		}
		return str_replace( array( '_', '-' ), ' ', ucfirst( $id ) );
	}

	/**
	 * Get read-only HTML for an entry's submitted data (used in modal and AJAX).
	 *
	 * @param int $entry_id Entry post ID.
	 * @return string HTML table or empty string.
	 */
	public static function get_entry_data_html( $entry_id ) {
		$form_id = self::get_entry_form_id( $entry_id );
		$data    = self::get_entry_data( $entry_id );
		if ( ! $form_id ) {
			return '';
		}
		if ( ! class_exists( 'CFB_Form_Post_Type' ) ) {
			return '';
		}
		$fields = CFB_Form_Post_Type::get_form_fields( $form_id );
		$flat   = CFB_Form_Post_Type::get_flattened_fields( $fields );
		$labels = array();
		$field_types = array();
		foreach ( $flat as $f ) {
			$id = isset( $f['id'] ) ? $f['id'] : '';
			if ( $id !== '' ) {
				$labels[ $id ] = self::get_field_display_label( $f, $id );
				$field_types[ $id ] = isset( $f['type'] ) ? $f['type'] : '';
			}
		}
		if ( empty( $data ) ) {
			return '<p>' . esc_html__( 'No submitted data for this entry.', 'bakery-forms' ) . '</p>';
		}
		$out = '<table class="widefat striped" style="margin:0;"><tbody>';
		foreach ( $data as $key => $value ) {
			$label = isset( $labels[ $key ] ) ? $labels[ $key ] : self::get_field_display_label( array( 'id' => $key ), $key );
			$type  = isset( $field_types[ $key ] ) ? $field_types[ $key ] : '';
			$cell  = self::format_entry_value_for_display( $value, $type );
			$out .= '<tr><th style="width:30%;vertical-align:top;">' . esc_html( $label ) . '</th><td>' . $cell . '</td></tr>';
		}
		$out .= self::source_rows_html( $entry_id ) . '</tbody></table>';
		return $out;
	}

	/** Table rows with the lead source of an entry; empty for older entries. */
	private static function source_rows_html( $entry_id ) {
		$out = '';
		foreach ( CFB_Source::rows( CFB_Source::get( $entry_id ) ) as $label => $value ) {
			$out .= '<tr><th style="width:30%;vertical-align:top;">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		return $out;
	}

	/**
	 * Build HTML body for admin notification email from form_id and entry data array.
	 * Used when sending email on submit (works even if entry is not saved).
	 *
	 * @param int   $form_id    Form post ID.
	 * @param array $entry_data Key-value map of field ids to submitted values.
	 * @param array $extra_rows Extra label => value rows below the fields (such as the lead source).
	 * @return string HTML fragment (table of label/value rows).
	 */
	public static function get_entry_data_html_from_array( $form_id, $entry_data, $extra_rows = array() ) {
		if ( ! $form_id || ! is_array( $entry_data ) ) {
			return '';
		}
		if ( ! class_exists( 'CFB_Form_Post_Type' ) ) {
			return '';
		}
		$fields = CFB_Form_Post_Type::get_form_fields( $form_id );
		$flat   = CFB_Form_Post_Type::get_flattened_fields( $fields );
		$labels = array();
		$field_types = array();
		foreach ( $flat as $f ) {
			$id = isset( $f['id'] ) ? $f['id'] : '';
			if ( $id !== '' ) {
				$labels[ $id ] = self::get_field_display_label( $f, $id );
				$field_types[ $id ] = isset( $f['type'] ) ? $f['type'] : '';
			}
		}
		if ( empty( $entry_data ) ) {
			return '<p>' . esc_html__( 'No submitted data.', 'bakery-forms' ) . '</p>';
		}
		$font = "'Quicksand', 'Helvetica Neue', Helvetica, Arial, sans-serif";
		$out = '<table border="0" cellpadding="0" cellspacing="0" role="presentation" width="100%" style="border-collapse:collapse;width:100%;max-width:560px;border:1px solid #d9e8fc;"><tbody>';
		$row_ix = 0;
		$rows = array();
		foreach ( $entry_data as $key => $value ) {
			$label = isset( $labels[ $key ] ) ? $labels[ $key ] : self::get_field_display_label( array( 'id' => $key ), $key );
			$rows[] = array( $label, $value, isset( $field_types[ $key ] ) ? $field_types[ $key ] : '' );
		}
		foreach ( $extra_rows as $label => $value ) {
			$rows[] = array( $label, $value, '' );
		}
		$total = count( $rows );
		foreach ( $rows as $row ) {
			list( $label, $value, $type ) = $row;
			$row_ix++;
			$is_even = ( $row_ix % 2 ) === 0;
			$label_bg = $is_even ? '#ecf4ff' : '#ffffff';
			$value_bg = $is_even ? '#ffffff' : '#f8fbff';
			$border = $row_ix < $total ? 'border-bottom:1px solid #d9e8fc;' : '';
			$cell = self::format_entry_value_for_email( $value, $type );
			$out .= '<tr><th bgcolor="' . $label_bg . '" style="width:36%;vertical-align:top;text-align:left;padding:14px 16px;' . $border . 'background-color:' . $label_bg . ';font-family:' . $font . ';font-size:14px;font-weight:600;color:#162951;">' . esc_html( $label ) . '</th>'
				. '<td bgcolor="' . $value_bg . '" style="padding:14px 16px;' . $border . 'background-color:' . $value_bg . ';font-family:' . $font . ';font-size:15px;color:#435780;">' . $cell . '</td></tr>';
		}
		$out .= '</tbody></table>';
		return $out;
	}

	/**
	 * Format a single entry value for admin notification emails.
	 *
	 * @param mixed $value Raw value (string or array of URLs for multiple files).
	 * @param string $field_type Field type (e.g. 'file', 'email').
	 * @return string Safe HTML.
	 */
	public static function format_entry_value_for_email( $value, $field_type = '' ) {
		$is_array = is_array( $value );
		$vals = $is_array ? $value : array( $value );
		$vals = array_filter( $vals, function ( $v ) { return $v !== '' && $v !== null; } );

		if ( empty( $vals ) ) {
			return '<span style="color:#999;">' . esc_html__( '(empty)', 'bakery-forms' ) . '</span>';
		}

		if ( $field_type === 'file' ) {
			$links = array();
			foreach ( $vals as $val ) {
				$val = (string) $val;
				if ( strpos( $val, 'http' ) === 0 || strpos( $val, '/' ) === 0 ) {
					$url = esc_url( $val );
					$text = strlen( $val ) > 60 ? __( 'View file', 'bakery-forms' ) : $val;
					$links[] = '<a href="' . $url . '" target="_blank" rel="noopener" style="color:#2f86f5;text-decoration:none;">' . esc_html( $text ) . '</a>';
				} else {
					$links[] = esc_html( $val );
				}
			}
			return implode( '<br>', $links );
		}

		$val = $is_array ? implode( ', ', $vals ) : (string) $value;
		if ( $field_type === 'email' && is_email( $val ) ) {
			return '<a href="mailto:' . esc_attr( $val ) . '" style="color:#2f86f5;text-decoration:none;">' . esc_html( $val ) . '</a>';
		}
		return esc_html( $val );
	}

	/**
	 * Format a single entry value for display (file URLs become clickable links).
	 *
	 * @param mixed  $value      Raw value (string or array of URLs for multiple files).
	 * @param string $field_type Field type (e.g. 'file').
	 * @return string Safe HTML (escaped text or link(s) for file URLs).
	 */
	public static function format_entry_value_for_display( $value, $field_type = '' ) {
		$is_array = is_array( $value );
		$vals     = $is_array ? $value : array( $value );
		$vals     = array_filter( $vals, function ( $v ) { return $v !== '' && $v !== null; } );

		if ( empty( $vals ) ) {
			return '<span style="color:#999;">' . esc_html__( '(empty)', 'bakery-forms' ) . '</span>';
		}

		if ( $field_type === 'file' ) {
			$links = array();
			foreach ( $vals as $val ) {
				$val = (string) $val;
				if ( strpos( $val, 'http' ) === 0 || strpos( $val, '/' ) === 0 ) {
					$url  = esc_url( $val );
					$text = strlen( $val ) > 60 ? __( 'View file', 'bakery-forms' ) : $val;
					$links[] = '<a href="' . $url . '" target="_blank" rel="noopener">' . esc_html( $text ) . '</a>';
				} else {
					$links[] = esc_html( $val );
				}
			}
			return implode( '<br>', $links );
		}

		$val = $is_array ? implode( ', ', $vals ) : (string) $value;
		return esc_html( $val );
	}

	/**
	 * Enqueue script and style for the custom Entries page (form entries list view).
	 */
	public function enqueue_entries_page_assets() {
		if ( ! isset( $_GET['page'] ) || $_GET['page'] !== 'cfb-entries' || empty( $_GET['form_id'] ) ) {
			return;
		}
		$base = BAKERY_FORMS_URL;
		$ver = defined( 'BAKERY_FORMS_VERSION' ) ? BAKERY_FORMS_VERSION : '1.0';
		wp_enqueue_style( 'cfb-admin-entries', $base . 'assets/css/admin-entries.css', array(), $ver );
		wp_enqueue_script( 'cfb-admin-entries', $base . 'assets/js/admin-entries.js', array( 'jquery' ), $ver, true );
		wp_localize_script( 'cfb-admin-entries', 'cfbEntries', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'cfb_entry_modal' ),
			'i18n'    => array(
					'loading' => __( 'Loading…', 'bakery-forms' ),
					'error' => __( 'Could not load entry.', 'bakery-forms' ),
					'close' => __( 'Close', 'bakery-forms' ),
					'markUnread' => __( 'Mark unread', 'bakery-forms' ),
			),
		) );
	}

	/**
	 * Get number of entries for a form.
	 *
	 * @param int $form_id Form post ID.
	 * @return int
	 */
	public static function get_entries_count_for_form( $form_id ) {
		$q = new \WP_Query( array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array( 'key' => '_cfb_form_id', 'value' => (int) $form_id ),
			),
		) );
		return (int) $q->found_posts;
	}

	/**
	 * Get number of unread entries for a form.
	 *
	 * @param int $form_id Form post ID.
	 * @return int
	 */
	public static function get_unread_count_for_form( $form_id ) {
		$q = new \WP_Query( array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields' => 'ids',
			'meta_query'     => array(
					'relation' => 'AND',
				array( 'key' => '_cfb_form_id', 'value' => (int) $form_id ),
					array(
						'relation' => 'OR',
						array( 'key' => '_cfb_read', 'compare' => 'NOT EXISTS' ),
						array( 'key' => '_cfb_read', 'value' => '1', 'compare' => '!=' ),
					),
			),
			) );
		return (int) $q->found_posts;
	}

	/**
	 * Whether an entry has been marked as read.
	 *
	 * @param int $entry_id Entry post ID.
	 * @return bool
	 */
	public static function is_entry_read( $entry_id ) {
		return get_post_meta( $entry_id, '_cfb_read', true ) === '1';
	}

	/**
	 * Get entries for a form (paginated, searchable, sortable).
	 *
	 * @param int $form_id Form post ID.
	 * @param array $args {
	 * @type int $paged Page number (1-based). Default 1.
	 * @type int $per_page Entries per page (0 = all). Default 0.
	 * @type string $search Free-text search against submitted field values. Default ''.
	 * @type string $order 'ASC' or 'DESC'. Default 'DESC'.
	 * @type string $unread_only Only unread entries when '1'. Default ''.
	 * }
	 * @return \WP_Query
	 */
	public static function query_entries_for_form( $form_id, $args = array() ) {
		$defaults = array(
			'paged' => 1,
			'per_page' => 0,
			'search' => '',
			'order' => 'DESC',
			'unread_only' => '',
		);
		$args = array_merge( $defaults, $args );

		$meta_query = array(
			array( 'key' => '_cfb_form_id', 'value' => (int) $form_id ),
		);
		if ( $args['unread_only'] === '1' ) {
			$meta_query[] = array(
				'relation' => 'OR',
				array( 'key' => '_cfb_read', 'compare' => 'NOT EXISTS' ),
				array( 'key' => '_cfb_read', 'value' => '1', 'compare' => '!=' ),
			);
		}

		$query_args = array(
			'post_type' => self::POST_TYPE,
			'post_status' => 'any',
			'orderby' => 'date',
			'order' => $args['order'] === 'ASC' ? 'ASC' : 'DESC',
			'paged' => max( 1, (int) $args['paged'] ),
			'meta_query' => $meta_query,
		);
		if ( (int) $args['per_page'] > 0 ) {
			$query_args['posts_per_page'] = (int) $args['per_page'];
		} else {
			$query_args['posts_per_page'] = -1;
		}
		if ( trim( (string) $args['search'] ) !== '' ) {
			// _cfb_data is stored serialized; a raw LIKE against the serialized text is good
			// enough for a simple entries search without needing a dedicated search index.
			$query_args['meta_query'][] = array(
				'key' => '_cfb_data',
				'value' => trim( (string) $args['search'] ),
				'compare' => 'LIKE',
			);
		}

		return new \WP_Query( $query_args );
	}

	/**
	 * Get entries for a form (newest first). Kept for backward compatibility.
	 *
	 * @param int $form_id Form post ID.
	 * @param int $limit Max entries (0 = all).
	 * @return \WP_Post[]
	 */
	public static function get_entries_for_form( $form_id, $limit = 0 ) {
		$q = self::query_entries_for_form( $form_id, array( 'per_page' => $limit ) );
		return $q->posts;
	}

	/**
	 * Render the custom Entries admin page: list forms (instances) or entries for one form.
	 */
	public function render_entries_page() {
		$form_id = isset( $_GET['form_id'] ) ? (int) $_GET['form_id'] : 0;

		if ( $form_id > 0 ) {
			$this->render_form_entries_list( $form_id );
			return;
		}

		$this->render_forms_list();
	}

	/**
	 * List all forms (instances) with entry count; each links to its entries.
	 */
	private function render_forms_list() {
		$forms = get_posts( array(
			'post_type'      => CFB_Form_Post_Type::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		) );

		$page_url = admin_url( 'admin.php?page=cfb-entries' );
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Form Entries', 'bakery-forms' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Select a form to view its submissions.', 'bakery-forms' ); ?></p>
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th scope="col" class="column-title"><?php esc_html_e( 'Form', 'bakery-forms' ); ?></th>
						<th scope="col" class="column-entries"><?php esc_html_e( 'Entries', 'bakery-forms' ); ?></th>
<th scope="col" class="column-entries"><?php esc_html_e( 'Unread', 'bakery-forms' ); ?></th>
						<th scope="col" class="column-actions"><?php esc_html_e( 'Actions', 'bakery-forms' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $forms ) ) : ?>
<tr><td colspan="4"><?php esc_html_e( 'No forms found. Create a form first.', 'bakery-forms' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $forms as $form ) : ?>
							<?php
		$count = self::get_entries_count_for_form( $form->ID );
		$unread = self::get_unread_count_for_form( $form->ID );
		$link = add_query_arg( 'form_id', $form->ID, $page_url );
							?>
							<tr>
<td class="column-title"><strong><a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $form->post_title ); ?></a></strong></td>
								<td class="column-entries"><?php echo (int) $count; ?></td>
<td class="column-entries"><?php echo $unread > 0 ? '<span class="cfb-unread-badge">' . (int) $unread . '</span>' : '&#8212;'; ?></td>
								<td class="column-actions"><a href="<?php echo esc_url( $link ); ?>" class="button button-small"><?php esc_html_e( 'View entries', 'bakery-forms' ); ?></a></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * List entries for one form: search, unread filter, sortable date, pagination,
	 * CSV export, bulk delete, and an always-available "View" detail modal.
	 */
	private function render_form_entries_list( $form_id ) {
		$form = get_post( $form_id );
		if ( ! $form || $form->post_type !== CFB_Form_Post_Type::POST_TYPE ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Form not found.', 'bakery-forms' ) . '</p></div>';
			return;
		}

		$fields = CFB_Form_Post_Type::get_form_fields( $form_id );
		$flat = CFB_Form_Post_Type::get_flattened_fields( $fields );
		$labels = array();
		$col_order = array();
		$field_types = array();
		foreach ( $flat as $f ) {
			$id = isset( $f['id'] ) ? $f['id'] : '';
			if ( $id !== '' ) {
				$labels[ $id ] = self::get_field_display_label( $f, $id );
				$col_order[] = $id;
				$field_types[ $id ] = isset( $f['type'] ) ? $f['type'] : '';
			}
		}
		$max_table_columns = 5;
		$col_order_table   = array_slice( $col_order, 0, $max_table_columns );

		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$order = ( isset( $_GET['order'] ) && strtoupper( $_GET['order'] ) === 'ASC' ) ? 'ASC' : 'DESC';
		$unread_only = ( isset( $_GET['status'] ) && $_GET['status'] === 'unread' ) ? '1' : '';
		$paged = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		$per_page = 20;

		$query = self::query_entries_for_form( $form_id, array(
				'paged' => $paged,
				'per_page' => $per_page,
				'search' => $search,
				'order' => $order,
				'unread_only' => $unread_only,
			) );
		$entries = $query->posts;

		$base_url = admin_url( 'admin.php?page=cfb-entries&form_id=' . (int) $form_id );
		$back_url = admin_url( 'admin.php?page=cfb-entries' );
		$deleted = isset( $_GET['deleted'] ) ? (int) $_GET['deleted'] : 0;
		$sort_url = add_query_arg( array(
				's' => $search !== '' ? $search : false,
				'status' => $unread_only === '1' ? 'unread' : false,
				'order' => $order === 'ASC' ? 'DESC' : 'ASC',
			), $base_url );
		$sort_indicator = $order === 'ASC' ? '&uarr;' : '&darr;';

		$export_url = wp_nonce_url(
			add_query_arg( array( 'action' => 'cfb_export_entries', 'form_id' => $form_id ), admin_url( 'admin-post.php' ) ),
			'cfb_export_entries_' . $form_id
		);
		?>
		<div class="wrap">
<?php if ( $deleted > 0 ) : ?>
<div class="notice notice-success is-dismissible"><p><?php echo esc_html( sprintf( _n( '%d entry deleted.', '%d entries deleted.', $deleted, 'bakery-forms' ), $deleted ) ); ?></p></div>
			<?php endif; ?>
			<p><a href="<?php echo esc_url( $back_url ); ?>">&larr; <?php esc_html_e( 'Back to forms', 'bakery-forms' ); ?></a></p>
			<h1 class="wp-heading-inline"><?php echo esc_html( sprintf( __( 'Entries: %s', 'bakery-forms' ), $form->post_title ) ); ?></h1>
<a href="<?php echo esc_url( $export_url ); ?>" class="page-title-action"><?php esc_html_e( 'Export CSV', 'bakery-forms' ); ?></a>

<ul class="subsubsub">
<li><a href="<?php echo esc_url( remove_query_arg( array( 'status', 'paged' ), $base_url ) ); ?>" class="<?php echo $unread_only === '' ? 'current' : ''; ?>"><?php esc_html_e( 'All', 'bakery-forms' ); ?></a> |</li>
<li><a href="<?php echo esc_url( add_query_arg( array( 'status' => 'unread', 'paged' => false ), $base_url ) ); ?>" class="<?php echo $unread_only === '1' ? 'current' : ''; ?>"><?php esc_html_e( 'Unread', 'bakery-forms' ); ?> <span class="count">(<?php echo (int) self::get_unread_count_for_form( $form_id ); ?>)</span></a></li>
</ul>

<form method="get" class="search-form">
<input type="hidden" name="page" value="cfb-entries">
<input type="hidden" name="form_id" value="<?php echo (int) $form_id; ?>">
<?php if ( $unread_only === '1' ) : ?><input type="hidden" name="status" value="unread"><?php endif; ?>
<p class="search-box">
<label class="screen-reader-text" for="cfb-entry-search-input"><?php esc_html_e( 'Search entries', 'bakery-forms' ); ?></label>
<input type="search" id="cfb-entry-search-input" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search submitted values…', 'bakery-forms' ); ?>">
<input type="submit" class="button" value="<?php esc_attr_e( 'Search entries', 'bakery-forms' ); ?>">
<?php if ( $search !== '' ) : ?>
<a href="<?php echo esc_url( remove_query_arg( array( 's', 'paged' ), $base_url ) ); ?>" class="button"><?php esc_html_e( 'Clear', 'bakery-forms' ); ?></a>
<?php endif; ?>
</p>
</form>

<form method="post" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
<input type="hidden" name="page" value="cfb-entries">
<input type="hidden" name="form_id" value="<?php echo (int) $form_id; ?>">
<input type="hidden" name="action" value="cfb_bulk_delete_entries">
<?php wp_nonce_field( 'cfb_bulk_delete_entries_' . $form_id ); ?>
<div class="tablenav top">
<div class="alignleft actions bulkactions">
<select name="bulk_action">
<option value=""><?php esc_html_e( 'Bulk actions', 'bakery-forms' ); ?></option>
<option value="delete"><?php esc_html_e( 'Delete', 'bakery-forms' ); ?></option>
</select>
<input type="submit" class="button action" value="<?php esc_attr_e( 'Apply', 'bakery-forms' ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete the selected entries?', 'bakery-forms' ) ); ?>');">
</div>
<div class="tablenav-pages">
<span class="displaying-num"><?php echo esc_html( sprintf( _n( '%d item', '%d items', $query->found_posts, 'bakery-forms' ), $query->found_posts ) ); ?></span>
</div>
</div>
<table class="wp-list-table widefat fixed striped">
<thead>
<tr>
<td class="manage-column check-column"><input type="checkbox" class="cfb-select-all"></td>
<th scope="col" class="column-date"><a href="<?php echo esc_url( $sort_url ); ?>"><?php esc_html_e( 'Date', 'bakery-forms' ); ?> <?php echo $sort_indicator; ?></a></th>
<?php foreach ( $col_order_table as $id ) : ?>
<th scope="col"><?php echo esc_html( $labels[ $id ] ); ?></th>
<?php endforeach; ?>
<th scope="col"><?php echo esc_html( CFB_Source::heading() ); ?></th>
<th scope="col" class="column-actions"><?php esc_html_e( 'Actions', 'bakery-forms' ); ?></th>
</tr>
</thead>
<tbody>
<?php if ( empty( $entries ) ) : ?>
<tr><td colspan="<?php echo count( $col_order_table ) + 4; ?>"><?php esc_html_e( 'No entries yet.', 'bakery-forms' ); ?></td></tr>
<?php else : ?>
<?php foreach ( $entries as $entry ) : ?>
<?php
		$data = self::get_entry_data( $entry->ID );
		$date = get_post_meta( $entry->ID, '_cfb_date', true );
		$is_read = self::is_entry_read( $entry->ID );
		$delete_url = add_query_arg( array(
				'page' => 'cfb-entries',
				'form_id' => $form_id,
				'action' => 'delete_entry',
				'entry_id' => $entry->ID,
				'_wpnonce' => wp_create_nonce( 'cfb_delete_entry_' . $entry->ID ),
			), admin_url( 'admin.php' ) );
		$toggle_url = add_query_arg( array(
				'page' => 'cfb-entries',
				'form_id' => $form_id,
				'action' => 'toggle_read',
				'entry_id' => $entry->ID,
				'_wpnonce' => wp_create_nonce( 'cfb_toggle_read_' . $entry->ID ),
			), admin_url( 'admin.php' ) );
		?>
<tr class="<?php echo $is_read ? '' : 'cfb-row-unread'; ?>">
<th class="check-column"><input type="checkbox" name="entry_ids[]" value="<?php echo (int) $entry->ID; ?>"></th>
<td class="column-date">
<?php if ( ! $is_read ) : ?><span class="cfb-unread-dot" title="<?php esc_attr_e( 'Unread', 'bakery-forms' ); ?>"></span><?php endif; ?>
<?php echo esc_html( $date ? $date : get_the_date( '', $entry ) ); ?>
</td>
<?php foreach ( $col_order_table as $id ) : ?>
<?php
		$raw = isset( $data[ $id ] ) ? $data[ $id ] : '';
		$type = isset( $field_types[ $id ] ) ? $field_types[ $id ] : '';
		echo '<td>' . self::format_entry_value_for_display( $raw, $type ) . '</td>';
		?>
<?php endforeach; ?>
<?php $source_label = CFB_Source::label( CFB_Source::get( $entry->ID ) ); ?>
<td><?php echo $source_label !== '' ? esc_html( $source_label ) : '&#8212;'; ?></td>
<td class="column-actions">
<a href="#" class="cfb-view-entry" data-entry-id="<?php echo (int) $entry->ID; ?>"><?php esc_html_e( 'View', 'bakery-forms' ); ?></a>
<span class="cfb-actions-sep">|</span>
<a href="<?php echo esc_url( $toggle_url ); ?>" class="cfb-toggle-read"><?php echo $is_read ? esc_html__( 'Mark unread', 'bakery-forms' ) : esc_html__( 'Mark read', 'bakery-forms' ); ?></a>
										<span class="cfb-actions-sep">|</span>
<a href="<?php echo esc_url( $delete_url ); ?>" class="cfb-delete-entry" onclick="return confirm('<?php echo esc_js( __( 'Delete this entry?', 'bakery-forms' ) ); ?>');"><?php esc_html_e( 'Delete', 'bakery-forms' ); ?></a>
</td>
</tr>
<?php endforeach; ?>
<?php endif; ?>
</tbody>
</table>
<div class="tablenav bottom">
<div class="tablenav-pages">
<?php
		echo paginate_links( array(
				'base' => add_query_arg( 'paged', '%#%', $base_url ),
				'format' => '',
				'current' => $paged,
				'total' => max( 1, (int) ceil( $query->found_posts / $per_page ) ),
				'prev_text' => __( '&laquo; Previous', 'bakery-forms' ),
				'next_text' => __( 'Next &raquo;', 'bakery-forms' ),
			) );
		?>
</div>
</div>
</form>

			<div id="cfb-entry-modal" class="cfb-modal" role="dialog" aria-hidden="true" style="display:none;">
				<div class="cfb-modal-overlay"></div>
				<div class="cfb-modal-content">
					<div class="cfb-modal-header">
						<h2 class="cfb-modal-title"><?php esc_html_e( 'Entry details', 'bakery-forms' ); ?></h2>
						<button type="button" class="cfb-modal-close" aria-label="<?php esc_attr_e( 'Close', 'bakery-forms' ); ?>">&times;</button>
					</div>
					<div class="cfb-modal-body">
						<div class="cfb-modal-loading"><?php esc_html_e( 'Loading…', 'bakery-forms' ); ?></div>
						<div class="cfb-modal-inner" style="display:none;"></div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle bulk-delete form submission from the entries list (checkbox selection).
	 */
	public function handle_bulk_delete_entries() {
		if ( ! isset( $_POST['action'] ) || $_POST['action'] !== 'cfb_bulk_delete_entries' ) {
			return;
		}
		if ( ! isset( $_POST['form_id'] ) ) {
			return;
		}
		$form_id = (int) $_POST['form_id'];
		check_admin_referer( 'cfb_bulk_delete_entries_' . $form_id );
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$bulk_action = isset( $_POST['bulk_action'] ) ? sanitize_text_field( wp_unslash( $_POST['bulk_action'] ) ) : '';
		$entry_ids = isset( $_POST['entry_ids'] ) && is_array( $_POST['entry_ids'] ) ? array_map( 'intval', $_POST['entry_ids'] ) : array();
		$deleted = 0;
		if ( $bulk_action === 'delete' && ! empty( $entry_ids ) ) {
			foreach ( $entry_ids as $entry_id ) {
				$entry = get_post( $entry_id );
				if ( $entry && $entry->post_type === self::POST_TYPE && current_user_can( 'delete_post', $entry_id ) ) {
					if ( wp_delete_post( $entry_id, true ) ) {
						$deleted++;
					}
				}
			}
		}
		$redirect = add_query_arg( array( 'page' => 'cfb-entries', 'form_id' => $form_id, 'deleted' => $deleted ), admin_url( 'admin.php' ) );
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Toggle an entry's read/unread status from the entries list row action.
	 */
	public function handle_toggle_read() {
		if ( ! isset( $_GET['page'] ) || $_GET['page'] !== 'cfb-entries' || ! isset( $_GET['action'] ) || $_GET['action'] !== 'toggle_read' ) {
			return;
		}
		$entry_id = isset( $_GET['entry_id'] ) ? (int) $_GET['entry_id'] : 0;
		$form_id = isset( $_GET['form_id'] ) ? (int) $_GET['form_id'] : 0;
		if ( $entry_id <= 0 || $form_id <= 0 ) {
			return;
		}
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'cfb_toggle_read_' . $entry_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $entry_id ) ) {
			return;
		}
		$entry = get_post( $entry_id );
		if ( ! $entry || $entry->post_type !== self::POST_TYPE ) {
			return;
		}
		update_post_meta( $entry_id, '_cfb_read', self::is_entry_read( $entry_id ) ? '0' : '1' );
		$redirect = add_query_arg( array( 'page' => 'cfb-entries', 'form_id' => $form_id ), admin_url( 'admin.php' ) );
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Stream all entries for a form as a CSV download.
	 */
	public function handle_export_entries() {
		$form_id = isset( $_GET['form_id'] ) ? (int) $_GET['form_id'] : 0;
		if ( $form_id <= 0 ) {
			wp_die( esc_html__( 'Invalid form.', 'bakery-forms' ) );
		}
		check_admin_referer( 'cfb_export_entries_' . $form_id );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'bakery-forms' ) );
		}
		$form = get_post( $form_id );
		if ( ! $form || $form->post_type !== CFB_Form_Post_Type::POST_TYPE ) {
			wp_die( esc_html__( 'Form not found.', 'bakery-forms' ) );
		}

		$fields = CFB_Form_Post_Type::get_form_fields( $form_id );
		$flat = CFB_Form_Post_Type::get_flattened_fields( $fields );
		$labels = array();
		$col_order = array();
		foreach ( $flat as $f ) {
			$id = isset( $f['id'] ) ? $f['id'] : '';
			if ( $id !== '' ) {
				$labels[ $id ] = self::get_field_display_label( $f, $id );
				$col_order[] = $id;
			}
		}

		$entries = self::get_entries_for_form( $form_id, 0 );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . sanitize_file_name( $form->post_title . '-entries-' . gmdate( 'Y-m-d' ) . '.csv' ) );

		$out = fopen( 'php://output', 'w' );
		fputs( $out, "\xEF\xBB\xBF" ); // UTF-8 BOM so Excel opens accented characters correctly.

		$header = array( 'Date' );
		foreach ( $col_order as $id ) {
			$header[] = $labels[ $id ];
		}
		$header[] = CFB_Source::heading();
		$header[] = 'utm_campaign';
		$header[] = 'utm_medium';
		$header[] = 'entry_page';
		fputcsv( $out, $header );

		foreach ( $entries as $entry ) {
			$data = self::get_entry_data( $entry->ID );
			$date = get_post_meta( $entry->ID, '_cfb_date', true );
			$row = array( $date ? $date : get_the_date( '', $entry ) );
			foreach ( $col_order as $id ) {
				$val = isset( $data[ $id ] ) ? $data[ $id ] : '';
				$row[] = is_array( $val ) ? implode( ', ', $val ) : (string) $val;
			}
			$source = CFB_Source::get( $entry->ID );
			$row[]  = CFB_Source::label( $source );
			foreach ( array( 'campaign', 'medium', 'entry' ) as $key ) {
				$value = isset( $source[ $key ] ) ? $source[ $key ] : '';
				// Comes from the address bar: keep a spreadsheet from running it as a formula.
				$row[] = preg_match( '/^[=+\-@]/', $value ) ? "'" . $value : $value;
			}
			fputcsv( $out, $row );
		}

		fclose( $out );
		exit;
	}

	/**
	 * Create an entry for a form submission.
	 *
	 * @param int   $form_id Form post ID.
	 * @param array $data    Field key => value (after ACF mapping keys).
	 * @return int|WP_Error Entry post ID or error.
	 */
	public static function create_entry( $form_id, $data ) {
		$form_id = (int) $form_id;
		$data    = is_array( $data ) ? $data : array();
		if ( $form_id <= 0 ) {
			return new \WP_Error( 'invalid_form', __( 'Invalid form ID.', 'bakery-forms' ) );
		}
		$form_title = get_the_title( $form_id );
		if ( $form_title === '' ) {
			$form_title = sprintf( __( 'Form #%d', 'bakery-forms' ), $form_id );
		}
		$title = sprintf(
			/* translators: 1: form title, 2: date */
			__( '%1$s – %2$s', 'bakery-forms' ),
			$form_title,
			current_time( 'Y-m-d H:i:s' )
		);

		// Allow entry creation by anyone (including logged-out) when submitting the form via AJAX.
		$allow_cap = doing_action( 'wp_ajax_cfb_submit_form' ) || doing_action( 'wp_ajax_nopriv_cfb_submit_form' );
		if ( $allow_cap ) {
			add_filter( 'map_meta_cap', array( __CLASS__, 'map_meta_cap_allow_entry_creation' ), 10, 4 );
		}

		$entry_id = wp_insert_post( array(
			'post_type'   => self::POST_TYPE,
			'post_title'  => $title,
			'post_status' => 'publish',
			'post_author' => get_current_user_id() ?: 0,
		), true );

		if ( $allow_cap ) {
			remove_filter( 'map_meta_cap', array( __CLASS__, 'map_meta_cap_allow_entry_creation' ), 10 );
		}

		if ( is_wp_error( $entry_id ) ) {
			return $entry_id;
		}

		update_post_meta( $entry_id, '_cfb_form_id', $form_id );
		update_post_meta( $entry_id, '_cfb_data', $data );
		update_post_meta( $entry_id, '_cfb_date', current_time( 'mysql' ) );

		return $entry_id;
	}

	/**
	 * Temporarily allow creating cfb_entry posts (for form submission by any user).
	 *
	 * @param array  $caps    Required capabilities.
	 * @param string $cap     Capability being checked.
	 * @param int    $user_id User ID.
	 * @param array  $args    Additional args (e.g. post ID).
	 * @return array
	 */
	public static function map_meta_cap_allow_entry_creation( $caps, $cap, $user_id, $args ) {
		$post_type = get_post_type_object( self::POST_TYPE );
		if ( ! $post_type || ! isset( $post_type->cap->create_posts ) || $cap !== $post_type->cap->create_posts ) {
			return $caps;
		}
		return array( 'exist' );
	}

	/**
	 * Get entry data.
	 *
	 * @param int $entry_id Entry post ID.
	 * @return array
	 */
	public static function get_entry_data( $entry_id ) {
		$data = get_post_meta( $entry_id, '_cfb_data', true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Get form ID for an entry.
	 *
	 * @param int $entry_id Entry post ID.
	 * @return int
	 */
	public static function get_entry_form_id( $entry_id ) {
		return (int) get_post_meta( $entry_id, '_cfb_form_id', true );
	}

	/**
	 * Add meta box on entry edit screen to display submitted form data.
	 */
	public function add_entry_data_meta_box() {
		add_meta_box(
			'cfb_entry_data',
			__( 'Submitted data', 'bakery-forms' ),
			array( $this, 'render_entry_data_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Render the entry data meta box (field labels and values).
	 *
	 * @param \WP_Post $post Entry post.
	 */
	public function render_entry_data_meta_box( $post ) {
		$entry_id = (int) $post->ID;
		$form_id  = self::get_entry_form_id( $entry_id );
		$data     = self::get_entry_data( $entry_id );

		if ( ! $form_id ) {
			echo '<p>' . esc_html__( 'No form linked to this entry.', 'bakery-forms' ) . '</p>';
			return;
		}

		$fields = CFB_Form_Post_Type::get_form_fields( $form_id );
		$flat   = CFB_Form_Post_Type::get_flattened_fields( $fields );
		$labels = array();
		$field_types = array();
		foreach ( $flat as $f ) {
			$id = isset( $f['id'] ) ? $f['id'] : '';
			if ( $id !== '' ) {
				$labels[ $id ] = self::get_field_display_label( $f, $id );
				$field_types[ $id ] = isset( $f['type'] ) ? $f['type'] : '';
			}
		}

		if ( empty( $data ) ) {
			echo '<p>' . esc_html__( 'No submitted data for this entry.', 'bakery-forms' ) . '</p>';
			return;
		}

		echo '<table class="widefat striped" style="margin:0;"><tbody>';
		foreach ( $data as $key => $value ) {
			$label = isset( $labels[ $key ] ) ? $labels[ $key ] : self::get_field_display_label( array( 'id' => $key ), $key );
			$type  = isset( $field_types[ $key ] ) ? $field_types[ $key ] : '';
			$cell  = self::format_entry_value_for_display( $value, $type );
			echo '<tr><th style="width:30%;vertical-align:top;">' . esc_html( $label ) . '</th><td>' . $cell . '</td></tr>';
		}
		echo self::source_rows_html( $entry_id ) . '</tbody></table>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
