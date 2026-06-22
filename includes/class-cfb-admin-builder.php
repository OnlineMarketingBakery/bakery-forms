<?php
/**
 * Admin form builder: drag-and-drop UI and form editor.
 *
 * @package Custom_Form_Builder
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CFB_Admin_Builder {

	private static $instance = null;

	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'save_post_cfb_form', array( $this, 'save_form_meta' ), 10, 2 );
		add_filter( 'manage_cfb_form_posts_columns', array( $this, 'form_columns' ) );
		add_action( 'manage_cfb_form_posts_custom_column', array( $this, 'form_column_content' ), 10, 2 );
	}

	public function add_meta_boxes() {
		add_meta_box(
			'cfb_form_builder',
			__( 'Bakery Forms', 'bakery-forms' ),
			array( $this, 'render_builder' ),
			'cfb_form',
			'normal',
			'high'
		);
		add_meta_box(
			'cfb_form_shortcode',
			__( 'Shortcode', 'bakery-forms' ),
			array( $this, 'render_shortcode' ),
			'cfb_form',
			'side'
		);
		add_meta_box(
			'cfb_form_settings',
			__( 'Form Settings', 'bakery-forms' ),
			array( $this, 'render_settings' ),
			'cfb_form',
			'side'
		);
	}

	public function enqueue_scripts( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || $screen->post_type !== 'cfb_form' || $screen->base !== 'post' ) {
			return;
		}

		wp_enqueue_style(
			'cfb-admin-builder',
			BAKERY_FORMS_URL . 'assets/css/admin-builder.css',
			array(),
			(string) filemtime( BAKERY_FORMS_PATH . 'assets/css/admin-builder.css' )
		);

		wp_enqueue_media();

		wp_enqueue_script(
			'cfb-admin-builder',
			BAKERY_FORMS_URL . 'assets/js/admin-builder.js',
			array( 'jquery', 'wp-api-fetch' ),
			(string) filemtime( BAKERY_FORMS_PATH . 'assets/js/admin-builder.js' ),
			true
		);

		$form_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
		$fields  = $form_id ? CFB_Form_Post_Type::get_form_fields( $form_id ) : array();
		$settings = $form_id ? CFB_Form_Post_Type::get_form_settings( $form_id ) : array();

		wp_localize_script( 'cfb-admin-builder', 'cfbBuilder', array(
			'formId'       => $form_id,
			'fields'       => $fields,
			'settings'     => $settings,
			'fieldTypes'   => CFB_Field_Types::get_builder_fields(),
			'restUrl'      => rest_url( 'bakery-forms/v1/' ),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'i18n'         => array(
				'addField'       => __( 'Add Field', 'bakery-forms' ),
				'fieldName'      => __( 'Field name', 'bakery-forms' ),
				'fieldNameHelp'  => __( 'Unique name for this field (used in entries/exports). Letters, numbers, underscores. Leave blank to use Field ID.', 'bakery-forms' ),
				'customId'       => __( 'Custom ID', 'bakery-forms' ),
				'customIdHelp'   => __( 'Applied to the input\'s id attribute for JavaScript/CSS targeting. Leave blank for default.', 'bakery-forms' ),
				'cssClass'       => __( 'CSS class', 'bakery-forms' ),
				'cssClassHelp'   => __( 'Optional space-separated classes added to the field wrapper for custom styling.', 'bakery-forms' ),
				'layout'         => __( 'Layout', 'bakery-forms' ),
				'layoutDefault'  => __( 'Default (block)', 'bakery-forms' ),
				'layoutInline'   => __( 'Inline (label + input on one line)', 'bakery-forms' ),
				'layoutHelp'     => __( 'Control how the label and input are arranged.', 'bakery-forms' ),
				'htmlContent'    => __( 'HTML Content', 'bakery-forms' ),
				'htmlContentHelp'=> __( 'Add any HTML: headings, paragraphs, lists, images, or layout divs. Example: &lt;h2&gt;Title&lt;/h2&gt;&lt;p&gt;Description text.&lt;/p&gt;', 'bakery-forms' ),
				'allowShortcodes'=> __( 'Process shortcodes', 'bakery-forms' ),
				'allowFullHtml'  => __( 'Allow full HTML', 'bakery-forms' ),
				'allowFullHtmlHelp' => __( 'Output content without sanitization so you can use any HTML (custom classes, iframes, etc.). Only enable if you need it.', 'bakery-forms' ),
				'rowBreakHelp'      => __( 'Fields after this item will appear on a new row and can sit side by side. Drag to reorder like other fields.', 'bakery-forms' ),
				'rowColumns'        => __( 'Columns', 'bakery-forms' ),
				'columns1'          => __( '1 (full width)', 'bakery-forms' ),
				'columns2'          => __( '2', 'bakery-forms' ),
				'columns3'          => __( '3', 'bakery-forms' ),
				'columns4'          => __( '4', 'bakery-forms' ),
				'groupLabel'         => __( 'Group label', 'bakery-forms' ),
				'groupLabelHelp'     => __( 'Title shown above this group on the form (e.g. "Gewenste gevelafwerking")', 'bakery-forms' ),
				'groupColumns'      => __( 'Row columns', 'bakery-forms' ),
				'groupColumnsHelp'   => __( 'Number of columns for rows inside this group.', 'bakery-forms' ),
				'addFieldToGroup'    => __( 'Add field to group', 'bakery-forms' ),
				'label'          => __( 'Label', 'bakery-forms' ),
				'placeholder'    => __( 'Placeholder', 'bakery-forms' ),
				'defaultValue'   => __( 'Default Value', 'bakery-forms' ),
				'required'       => __( 'Required', 'bakery-forms' ),
				'formula'        => __( 'Formula', 'bakery-forms' ),
				'formulaHelp'    => __( 'Use {field_1}, {field_2} for field values. Example: {field_1} * {field_2}', 'bakery-forms' ),
				'mergeTemplate'  => __( 'Template', 'bakery-forms' ),
				'mergeTemplateHelp' => __( 'Use {field_1}, {field_2} to insert the value of other fields. Updates live as the user fills the form.', 'bakery-forms' ),
				'choices'        => __( 'Choices', 'bakery-forms' ),
				'value'          => __( 'Value', 'bakery-forms' ),
				'option'         => __( 'Option', 'bakery-forms' ),
				'choiceStyle'    => __( 'Display as', 'bakery-forms' ),
				'choiceStyleList'=> __( 'List (default)', 'bakery-forms' ),
				'choiceStyleCards'=> __( 'Image cards', 'bakery-forms' ),
				'choiceStyleHelp' => __( 'Image cards show each option as a card with image, title, description, and optional badge.', 'bakery-forms' ),
				'radioDefaultSelected' => __( 'Default selected', 'bakery-forms' ),
				'radioDefaultSelectedHelp' => __( 'Which option should be selected by default. Choose None for no default.', 'bakery-forms' ),
				'noDefault'       => __( 'None', 'bakery-forms' ),
				'dependsOn'       => __( 'Show when', 'bakery-forms' ),
				'dependsOnNone'   => __( '— None —', 'bakery-forms' ),
				'dependsOnHelp'   => __( 'Show this field only when the selected field has one of the values below.', 'bakery-forms' ),
				'dependsOnValues' => __( 'When value is (comma-separated)', 'bakery-forms' ),
				'dependsOnValuesHelp' => __( 'Enter values from the other field; this field is shown when that field\'s value matches one of these.', 'bakery-forms' ),
				'choiceDescription' => __( 'Description', 'bakery-forms' ),
				'choiceImage'    => __( 'Image URL', 'bakery-forms' ),
				'selectImage'    => __( 'Select image', 'bakery-forms' ),
				'clearImage'     => __( 'Clear', 'bakery-forms' ),
				'choiceBadge'    => __( 'Badge (e.g. POPULAR)', 'bakery-forms' ),
				'choicesFrom'    => __( 'Choices from', 'bakery-forms' ),
				'choicesFromManual' => __( 'Manual (enter below)', 'bakery-forms' ),
				'mapLabelFrom'   => __( 'Title/Label from', 'bakery-forms' ),
				'mapImageFrom'   => __( 'Image from', 'bakery-forms' ),
				'mapDescFrom'    => __( 'Description from', 'bakery-forms' ),
				'mapBadgeFrom'   => __( 'Badge from', 'bakery-forms' ),
				'mapValueFrom'   => __( 'Value from', 'bakery-forms' ),
				'rowIndex'       => __( 'Row index (0, 1, 2…)', 'bakery-forms' ),
				'noneOptional'   => __( '— None —', 'bakery-forms' ),
				'addChoice'      => __( 'Add choice', 'bakery-forms' ),
				'remove'         => __( 'Remove', 'bakery-forms' ),
				'dragToReorder'  => __( 'Drag to reorder', 'bakery-forms' ),
				'dragLabel'      => __( 'Drag', 'bakery-forms' ),
				'min'            => __( 'Min', 'bakery-forms' ),
				'max'            => __( 'Max', 'bakery-forms' ),
				'step'           => __( 'Step', 'bakery-forms' ),
				'decimals'       => __( 'Decimals', 'bakery-forms' ),
				'format'         => __( 'Format', 'bakery-forms' ),
				'decimal'        => __( 'Decimal', 'bakery-forms' ),
				'currency'       => __( 'Currency', 'bakery-forms' ),
				'percentage'     => __( 'Percentage', 'bakery-forms' ),
				'stepTitle'      => __( 'Step title', 'bakery-forms' ),
				'stepTitleHelp'  => __( 'Title shown for the next step (e.g. "Contact details")', 'bakery-forms' ),
				'sectionTitleStepHelp' => __( 'If this is the first section in the form, it is used as the name of Step 1 in the progress bar.', 'bakery-forms' ),
				'nextLabel'      => __( 'Next button text', 'bakery-forms' ),
				'prevLabel'      => __( 'Previous button text', 'bakery-forms' ),
				'sectionTitle'   => __( 'Section title', 'bakery-forms' ),
				'sectionDesc'    => __( 'Section description (optional)', 'bakery-forms' ),
				'accept'         => __( 'Accept file types', 'bakery-forms' ),
				'acceptHelp'     => __( 'Optional: leave empty for any file, or set e.g. image/*,.pdf', 'bakery-forms' ),
				'acceptAny'      => __( 'Any file type', 'bakery-forms' ),
				'acceptImages'   => __( 'Images only (image/*)', 'bakery-forms' ),
				'acceptDocuments'=> __( 'Documents (.pdf, .doc, .docx)', 'bakery-forms' ),
				'acceptImagesPdf'=> __( 'Images and PDF', 'bakery-forms' ),
				'acceptAudio'    => __( 'Audio', 'bakery-forms' ),
				'acceptVideo'    => __( 'Video', 'bakery-forms' ),
				'acceptCustom'   => __( 'Custom (enter below)', 'bakery-forms' ),
				'maxSize'        => __( 'Max file size (MB)', 'bakery-forms' ),
				'allowMultipleFiles' => __( 'Allow multiple files', 'bakery-forms' ),
				'allowMultipleFilesHelp' => __( 'User can select one or more files at once.', 'bakery-forms' ),
				'defaultFromToday'   => __( 'Default From date to today', 'bakery-forms' ),
				'defaultFromTodayHelp'=> __( 'Pre-fill the From date with the current date.', 'bakery-forms' ),
				'allowFromPast'       => __( 'Allow From date before today', 'bakery-forms' ),
				'allowFromPastHelp'   => __( 'When unchecked, the From date cannot be before the current date.', 'bakery-forms' ),
				'allowMultipleSelections' => __( 'Allow multiple selections', 'bakery-forms' ),
				'allowMultipleSelectionsHelp' => __( 'User can select more than one option.', 'bakery-forms' ),
				'saved'          => __( 'Saved.', 'bakery-forms' ),
				'error'          => __( 'Error saving.', 'bakery-forms' ),
				'displayOnly'    => __( 'Display only (don\'t save in entries)', 'bakery-forms' ),
				'displayOnlyHelp'=> __( 'When checked, this field is shown to the user but its value is not stored in form entries.', 'bakery-forms' ),
			),
		) );
	}

	public function render_builder( $post ) {
		?>
		<div id="cfb-form-builder" class="cfb-builder-wrap">
			<div class="cfb-fields-palette-wrap">
				<div class="cfb-omb-brand">
					<span class="cfb-omb-title"><?php esc_html_e( 'Add fields', 'bakery-forms' ); ?></span>
				</div>
				<ul class="cfb-palette-list" id="cfb-palette-list">
					<?php
					foreach ( CFB_Field_Types::get_builder_fields() as $key => $def ) {
						echo '<li class="cfb-palette-item" data-type="' . esc_attr( $key ) . '" title="' . esc_attr( $def['label'] ) . '">';
						echo '<span class="dashicons ' . esc_attr( $def['icon'] ) . '"></span>';
						echo '<span class="cfb-palette-label">' . esc_html( $def['label'] ) . '</span>';
						echo '</li>';
					}
					?>
				</ul>
			</div>
			<div class="cfb-builder-layout">
				<div class="cfb-form-canvas">
					<h3><?php esc_html_e( 'Form layout', 'bakery-forms' ); ?></h3>
					<p class="cfb-drag-hint"><?php esc_html_e( 'Click a field type to add it. Use the "Drag" handle on the left of each row to reorder.', 'bakery-forms' ); ?></p>
					<ul class="cfb-form-fields-list" id="cfb-form-fields-list">
						<!-- Populated by JS -->
					</ul>
				</div>
				<div class="cfb-field-settings" id="cfb-field-settings">
					<h3><?php esc_html_e( 'Field settings', 'bakery-forms' ); ?></h3>
					<p class="cfb-select-field-hint"><?php esc_html_e( 'Select a field to edit its settings.', 'bakery-forms' ); ?></p>
					<div class="cfb-field-settings-inner" id="cfb-field-settings-inner"></div>
				</div>
			</div>
			<input type="hidden" name="cfb_fields_json" id="cfb_fields_json" value="" />
		</div>
		<?php
	}

	public function render_shortcode( $post ) {
		if ( $post->post_status !== 'publish' ) {
			echo '<p>' . esc_html__( 'Publish the form to get the shortcode.', 'bakery-forms' ) . '</p>';
			return;
		}
		$shortcode = '[cfb_form id="' . (int) $post->ID . '"]';
		echo '<p><input type="text" class="widefat" readonly value="' . esc_attr( $shortcode ) . '" onclick="this.select();" /></p>';
	}

	public function render_settings( $post ) {
		$settings = CFB_Form_Post_Type::get_form_settings( $post->ID );
		$fields   = CFB_Form_Post_Type::get_form_fields( $post->ID );
		$num_breaks = CFB_Form_Post_Type::count_page_breaks( $fields );
		$step_titles = isset( $settings['step_titles'] ) && is_array( $settings['step_titles'] ) ? $settings['step_titles'] : array();
		?>
		<p>
			<label for="cfb_submit_label"><?php esc_html_e( 'Submit button text', 'bakery-forms' ); ?></label>
			<input type="text" id="cfb_submit_label" name="cfb_settings[submit_label]" class="widefat" value="<?php echo esc_attr( $settings['submit_label'] ); ?>" />
		</p>
		<p>
			<label for="cfb_success_message"><?php esc_html_e( 'Success message (confirmation shown to user after submit)', 'bakery-forms' ); ?></label>
			<textarea id="cfb_success_message" name="cfb_settings[success_message]" class="widefat" rows="3"><?php echo esc_textarea( $settings['success_message'] ); ?></textarea>
		</p>
		<p>
			<label for="cfb_redirect_page"><?php esc_html_e( 'Redirect after submit', 'bakery-forms' ); ?></label>
			<?php
			$redirect_url = isset( $settings['redirect_url'] ) ? trim( (string) $settings['redirect_url'] ) : '';
			$pages        = get_posts( array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'numberposts'    => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'posts_per_page' => -1,
			) );
			$page_urls    = array();
			foreach ( $pages as $page ) {
				$page_urls[ get_permalink( $page ) ] = $page->post_title;
			}
			$redirect_is_page = $redirect_url && isset( $page_urls[ $redirect_url ] );
			?>
			<select id="cfb_redirect_page" class="widefat">
				<option value=""><?php esc_html_e( 'No redirect (show success message)', 'bakery-forms' ); ?></option>
				<?php foreach ( $page_urls as $url => $title ) : ?>
					<option value="<?php echo esc_attr( $url ); ?>" <?php selected( $redirect_url, $url ); ?>><?php echo esc_html( $title ); ?></option>
				<?php endforeach; ?>
				<option value="__custom__" <?php selected( $redirect_url && ! $redirect_is_page ); ?>><?php esc_html_e( 'Custom URL...', 'bakery-forms' ); ?></option>
			</select>
			<input type="text" id="cfb_redirect_url_custom" class="widefat" style="margin-top:6px; display:<?php echo ( $redirect_url && ! $redirect_is_page ) ? 'block' : 'none'; ?>;" placeholder="<?php esc_attr_e( 'Enter full URL', 'bakery-forms' ); ?>" value="<?php echo $redirect_url && ! $redirect_is_page ? esc_attr( $redirect_url ) : ''; ?>" />
			<input type="hidden" id="cfb_redirect_url" name="cfb_settings[redirect_url]" value="<?php echo esc_attr( $redirect_url ); ?>" />
			<span class="description"><?php esc_html_e( 'Choose a page to redirect to after successful submit, or leave as "No redirect" to show the success message.', 'bakery-forms' ); ?></span>
		</p>
		<script>
		(function() {
			var sel = document.getElementById('cfb_redirect_page');
			var customInput = document.getElementById('cfb_redirect_url_custom');
			var hidden = document.getElementById('cfb_redirect_url');
			if (!sel || !customInput || !hidden) return;
			function sync() {
				var val = sel.value;
				if (val === '__custom__') {
					customInput.style.display = 'block';
					hidden.value = customInput.value.trim();
				} else {
					customInput.style.display = 'none';
					hidden.value = val || '';
				}
			}
			sel.addEventListener('change', sync);
			customInput.addEventListener('input', sync);
			customInput.addEventListener('change', sync);
		})();
		</script>
		<p>
			<label><input type="checkbox" name="cfb_settings[save_entries]" value="1" <?php checked( ! empty( $settings['save_entries'] ) ); ?> /> <?php esc_html_e( 'Save entries', 'bakery-forms' ); ?></label>
		</p>
		<p>
			<label><input type="checkbox" name="cfb_settings[send_admin_email]" value="1" <?php checked( ! isset( $settings['send_admin_email'] ) || ! empty( $settings['send_admin_email'] ) ); ?> /> <?php esc_html_e( 'Send notification email to admin on submit', 'bakery-forms' ); ?></label>
		</p>
		<p class="cfb-admin-email-row">
			<label for="cfb_admin_email"><?php esc_html_e( 'Notification email address', 'bakery-forms' ); ?></label>
			<input type="email" id="cfb_admin_email" name="cfb_settings[admin_email]" class="widefat" value="<?php echo esc_attr( isset( $settings['admin_email'] ) ? $settings['admin_email'] : '' ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" />
			<span class="description"><?php esc_html_e( 'Leave empty to use the site admin email.', 'bakery-forms' ); ?></span>
		</p>
		<?php
		$max_steps = 15;
		$num_steps_initial = $num_breaks > 0 ? $num_breaks + 1 : 0;
		?>
		<div id="cfb-settings-step-titles-container" class="cfb-settings-step-titles" style="margin:1em 0;<?php echo $num_breaks === 0 ? ' display:none;' : ''; ?>">
			<p><strong><?php esc_html_e( 'Step titles', 'bakery-forms' ); ?></strong></p>
			<p class="description" style="margin-bottom:8px;"><?php esc_html_e( 'One title per step (you have one step more than page breaks). Shown in the progress bar. Updates when you add/remove page breaks.', 'bakery-forms' ); ?></p>
			<?php for ( $i = 0; $i < $max_steps; $i++ ) : ?>
			<p class="cfb-step-title-row" data-step-index="<?php echo (int) $i; ?>"<?php echo $i >= $num_steps_initial ? ' style="display:none;"' : ''; ?>>
				<label for="cfb_step_title_<?php echo (int) $i; ?>"><?php echo esc_html( sprintf( __( 'Step %d title', 'bakery-forms' ), $i + 1 ) ); ?></label>
				<input type="text" id="cfb_step_title_<?php echo (int) $i; ?>" name="cfb_settings[step_titles][<?php echo (int) $i; ?>]" class="widefat" value="<?php echo esc_attr( isset( $step_titles[ $i ] ) ? $step_titles[ $i ] : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. Contact details', 'bakery-forms' ); ?>" />
			</p>
			<?php endfor; ?>
		</div>
		<p>
			<label for="cfb_default_row_columns"><?php esc_html_e( 'Default row columns', 'bakery-forms' ); ?></label>
			<input type="number" id="cfb_default_row_columns" name="cfb_settings[default_row_columns]" min="1" max="12" value="<?php echo esc_attr( isset( $settings['default_row_columns'] ) ? max( 1, min( 12, (int) $settings['default_row_columns'] ) ) : 1 ); ?>" />
			<p class="description"><?php esc_html_e( "Number of columns for the first row in each step when there's no 'New row' before it (1–12).", 'bakery-forms' ); ?></p>
		</p>
		<p>
			<label for="cfb_custom_css"><?php esc_html_e( 'Custom CSS', 'bakery-forms' ); ?></label>
			<textarea id="cfb_custom_css" name="cfb_settings[custom_css]" class="widefat" rows="8" placeholder="<?php esc_attr_e( 'e.g. .my-radio input { appearance: none; width: 20px; height: 20px; border-radius: 50%; }', 'bakery-forms' ); ?>"><?php echo esc_textarea( isset( $settings['custom_css'] ) ? $settings['custom_css'] : '' ); ?></textarea>
			<p class="description"><?php echo esc_html( sprintf( __( 'Optional CSS for this form. Use field CSS classes or Custom IDs from Field settings to target elements. Scope to this form with: .cfb-form-wrapper[data-form-id="%d"] .your-class', 'bakery-forms' ), (int) $post->ID ) ); ?></p>
		</p>
		<?php
	}

	public function save_form_meta( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( isset( $_POST['cfb_settings'] ) && is_array( $_POST['cfb_settings'] ) ) {
			$settings = wp_unslash( $_POST['cfb_settings'] );
			if ( ! empty( $_POST['cfb_fields_json'] ) ) {
				$decoded = json_decode( stripslashes( $_POST['cfb_fields_json'] ), true );
				if ( is_array( $decoded ) ) {
					$num_breaks = CFB_Form_Post_Type::count_page_breaks( $decoded );
					if ( $num_breaks === 0 ) {
						$settings['step_titles'] = array();
					} else {
						$num_steps = $num_breaks + 1;
						$step_titles = isset( $settings['step_titles'] ) && is_array( $settings['step_titles'] ) ? array_values( $settings['step_titles'] ) : array();
						$settings['step_titles'] = array_slice( $step_titles, 0, $num_steps );
					}
				}
			}
			CFB_Form_Post_Type::save_form_settings( $post_id, $settings );
		}
		// Fields are saved via REST from the builder JS; if not using REST we could save from cfb_fields_json here
		if ( ! empty( $_POST['cfb_fields_json'] ) ) {
			$decoded = json_decode( stripslashes( $_POST['cfb_fields_json'] ), true );
			if ( is_array( $decoded ) ) {
				CFB_Form_Post_Type::save_form_fields( $post_id, $decoded );
			}
		}
	}

	public function form_columns( $columns ) {
		$new = array();
		$new['cb'] = $columns['cb'];
		$new['title'] = $columns['title'];
		$new['cfb_shortcode'] = __( 'Shortcode', 'bakery-forms' );
		$new['date'] = $columns['date'];
		return $new;
	}

	public function form_column_content( $column, $post_id ) {
		if ( $column === 'cfb_shortcode' ) {
			echo '<code>[cfb_form id="' . (int) $post_id . '"]</code>';
		}
	}
}
