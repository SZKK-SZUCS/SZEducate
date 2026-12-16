<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SZEducate_Client {

	public function init() {
		add_action( 'admin_init', array( $this, 'assign_admin_caps' ) );

		add_action( 'init', array( $this, 'register_course_cpt' ) );
		add_action( 'init', array( $this, 'register_dynamic_taxonomies' ) );
		
		add_action( 'szeducate_background_sync', array( $this, 'sync_course_to_hub' ) );

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_react_app' ) );
		add_action( 'edit_form_after_title', array( $this, 'render_react_root' ) );

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_list_assets' ) );
		
		add_filter( 'use_block_editor_for_post_type', array( $this, 'disable_gutenberg' ), 100, 2 );
		
		add_action( 'admin_head', array( $this, 'clean_admin_ui' ) );
		
		add_action( 'pre_get_posts', array( $this, 'filter_courses_by_permissions' ) );
		add_action( 'template_redirect', array( $this, 'block_unpermitted_course_page' ) );
		
		add_action( 'admin_menu', array( $this, 'remove_add_new_menu' ), 999 );
		add_filter( 'post_row_actions', array( $this, 'modify_list_actions' ), 10, 2 );
		// Nagyon kései prioritás (999), hogy ez BIZTOSAN a "Duplicate Page" (és bármilyen más,
		// duplikálást kínáló) plugin sor-műveletének hozzáadása UTÁN fusson - egy véletlen
		// kattintás a duplikáló gombra egy a Hub-tól teljesen független, "árva" WP-bejegyzést
		// hoz létre (nincs sora az egyedi adattáblában), amit a Képzések listája emiatt el is
		// rejt, gyakorlatilag megtalálhatatlanná téve admin felületről.
		add_filter( 'post_row_actions', array( $this, 'remove_duplicate_action' ), 999, 2 );

		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'init', array( $this, 'add_seo_rewrite_rules' ) );

		// Kései prioritás itt is, ugyanazért, mint a post_row_actions-nél feljebb - hogy a
		// duplikátum-eltávolítás a szűrő végén biztosan lássa (és eltávolíthassa) a "Duplicate
		// Page" (vagy hasonló) plugin által esetlegesen hozzáadott tömeges műveletet is.
		add_filter( 'bulk_actions-edit-sz_course', array( $this, 'add_custom_bulk_actions' ), 999 );
		add_action( 'admin_footer-edit.php', array( $this, 'bulk_admin_footer_js' ) );
		add_action( 'admin_footer-edit.php', array( $this, 'render_lock_status_script' ) );
		add_action( 'wp_ajax_szeducate_process_bulk_status', array( $this, 'ajax_process_bulk_status' ) );

		if ( ! wp_next_scheduled( 'szeducate_daily_expiration_check' ) ) {
			wp_schedule_event( time(), 'daily', 'szeducate_daily_expiration_check' );
		}
		add_action( 'szeducate_daily_expiration_check', array( $this, 'process_daily_expirations' ) );

		add_action( 'in_admin_header', array( $this, 'render_advanced_filter_panel' ) );

		add_action( 'rest_api_init', array( $this, 'register_client_endpoints' ) );

		add_filter( 'pre_trash_post', array( $this, 'bypass_trash_for_courses' ), 10, 2 );
		add_action( 'before_delete_post', array( $this, 'process_course_deletion' ), 10, 1 );

		add_filter( 'manage_sz_course_posts_columns', array( $this, 'add_list_columns' ) );
		add_action( 'manage_sz_course_posts_custom_column', array( $this, 'render_list_column' ), 10, 2 );
	}

	private $list_row_cache = array();

	// Három új oszlop a Képzések listájában: a Képzési Forma (rögtön a cím után, hogy a
	// legfontosabb besorolás első pillantásra látszódjon), valamint mikor és ki módosította
	// utoljára a Képzést - akár helyben szerkesztették, akár egy MÁSIK kliensről érkezett be
	// a szinkron.
	public function add_list_columns( $columns ) {
		$new_columns = array();
		foreach ( $columns as $key => $label ) {
			$new_columns[ $key ] = $label;
			if ( $key === 'title' ) {
				$new_columns['szeducate_course_type'] = 'Képzési Forma';
				$new_columns['szeducate_updated_at']  = 'Utoljára módosítva';
				$new_columns['szeducate_updated_by']  = 'Módosította';
			}
		}
		return $new_columns;
	}

	private function get_course_row_for_list( $post_id ) {
		if ( isset( $this->list_row_cache[ $post_id ] ) ) return $this->list_row_cache[ $post_id ];

		global $wpdb;
		$table_name = $wpdb->prefix . 'szeducate_courses_data';
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT updated_at, updated_by, course_data FROM $table_name WHERE local_post_id = %d", $post_id ), ARRAY_A );

		$this->list_row_cache[ $post_id ] = $row ? $row : false;
		return $this->list_row_cache[ $post_id ];
	}

	public function render_list_column( $column, $post_id ) {
		$known_columns = array( 'szeducate_course_type', 'szeducate_updated_at', 'szeducate_updated_by' );
		if ( ! in_array( $column, $known_columns, true ) ) return;

		$row = $this->get_course_row_for_list( $post_id );

		if ( $column === 'szeducate_course_type' ) {
			$course_data = $row && ! empty( $row['course_data'] ) ? json_decode( $row['course_data'], true ) : null;
			$course_type = is_array( $course_data ) && ! empty( $course_data['kepzesi_forma'] ) ? $course_data['kepzesi_forma'] : '';
			echo $course_type !== '' ? esc_html( $course_type ) : '&#8212;';
		}

		if ( $column === 'szeducate_updated_at' ) {
			if ( $row && ! empty( $row['updated_at'] ) ) {
				$timestamp = strtotime( $row['updated_at'] );
				echo esc_html( date_i18n( 'Y.m.d. H:i', $timestamp ) );
			} else {
				echo '&#8212;';
			}
		}

		if ( $column === 'szeducate_updated_by' ) {
			echo $row && ! empty( $row['updated_by'] ) ? esc_html( $row['updated_by'] ) : '&#8212;';
		}
	}

	// Az 'edit_sz_courses' jogosultság korábban KIZÁRÓLAG az Adminisztrátor szerepkörhöz
	// lett hozzáadva - ezáltal a kód több helyen ellenőrzi ugyan a szűkebb jogosultságot,
	// a gyakorlatban mégis csak a teljes site-adminisztrátor tudta valaha ténylegesen
	// elérni. Az Editor (Szerkesztő) szerepkör innentől szintén megkapja, hogy a Képzések
	// kezelése átadható legyen anélkül, hogy valakinek teljes manage_options jogot kellene adni.
	public function assign_admin_caps() {
		$caps = array(
			'edit_sz_course', 'read_sz_course', 'delete_sz_course',
			'edit_sz_courses', 'edit_others_sz_courses', 'publish_sz_courses',
			'read_private_sz_courses', 'delete_sz_courses', 'delete_private_sz_courses',
			'delete_published_sz_courses', 'delete_others_sz_courses',
			'edit_private_sz_courses', 'edit_published_sz_courses'
		);

		foreach ( array( 'administrator', 'editor' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( $role && ! $role->has_cap( 'edit_sz_courses' ) ) {
				foreach ( $caps as $cap ) {
					$role->add_cap( $cap );
				}
			}
		}
	}

	public function register_query_vars( $vars ) {
		$vars[] = 'sz_seo_keyword';
		$vars[] = 'sz_seo_field';
		return $vars;
	}

	public function add_seo_rewrite_rules() {
		add_rewrite_rule(
			'^([^/]+)/([^/]+)/([^/]+)/?$',
			'index.php?pagename=$matches[1]&sz_seo_field=$matches[2]&sz_seo_keyword=$matches[3]',
			'top'
		);
	}

	public function enqueue_list_assets( $hook ) {
		global $typenow;
		if ( $hook === 'edit.php' && $typenow === 'sz_course' ) {
			wp_enqueue_style( 'select2-css', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css' );
			wp_enqueue_script( 'select2-js', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js', array('jquery'), '4.1.0', true );
		}
	}

	public function render_advanced_filter_panel() {
		global $typenow, $wpdb;
		if ( $typenow !== 'sz_course' ) return;

		$schema = json_decode( get_option( 'szeducate_local_schema', '[]' ), true );
		if ( ! is_array( $schema ) ) return;

		$filterable_fields = array();
		foreach ( $schema as $group ) {
			if ( empty( $group['fields'] ) ) continue;
			foreach ( $group['fields'] as $field ) {
				if ( !empty($field['is_filterable']) && in_array($field['type'], array('select', 'radio', 'checkbox', 'boolean', 'true_false')) ) {
					$filterable_fields[$field['key']] = $field;
				}
			}
		}

		if ( empty($filterable_fields) ) return;

		$perms = json_decode( get_option('szeducate_client_permissions', '{}'), true );
		$all_courses = self::get_cached_courses_data();

		$permitted_data = array();
		
		foreach ( $all_courses as $c ) {
			$data = json_decode( $c['course_data'], true );
			if ( ! is_array($data) ) continue;

			$has_permission = true;
			$has_permission = $this->evaluate_conditions( self::get_local_conditions(), $data );

			if ( $has_permission ) {
				$permitted_data[] = $data;
			}
		}

		$dynamic_options = array();
		foreach ( $filterable_fields as $key => $field ) {
			$dynamic_options[$key] = array();
		}

		foreach ( $permitted_data as $data ) {
			foreach ( $filterable_fields as $key => $field ) {
				if ( isset( $data[$key] ) ) {
					$val = $data[$key];
					if ( $field['type'] === 'boolean' || $field['type'] === 'true_false' ) {
						$str_val = $val ? 'true' : 'false';
						$dynamic_options[$key][$str_val] = $val ? 'Igen' : 'Nem';
					} else {
						$parts = is_array($val) ? $val : explode(';', (string)$val);
						foreach ( $parts as $p ) {
							$p = trim($p);
							if ( $p !== '' ) {
								$dynamic_options[$key][$p] = $p;
							}
						}
					}
				}
			}
		}

		foreach ( $dynamic_options as $key => $opts ) {
			ksort($dynamic_options[$key]);
		}

		?>
		<div id="sz-filter-panel-wrapper" style="display: none; margin-top: 15px;">
			<div id="sz-filter-panel" style="padding: 20px; background: #fff; border: 1px solid #c3c4c7; box-shadow: 0 1px 1px rgba(0,0,0,.04); border-radius: 4px;">
				<form method="GET" action="edit.php">
					<input type="hidden" name="post_type" value="sz_course">
					<h3 style="margin-top: 0; margin-bottom: 20px; font-size: 14px;">Speciális Képzés Szűrők</h3>
					
					<div style="display: flex; flex-wrap: wrap; gap: 20px; margin-bottom: 20px;">
						<?php foreach ( $filterable_fields as $field_key => $field ) : 
							$options = $dynamic_options[$field_key];
							if ( empty($options) ) continue;
							
							$get_key = 'szf_' . $field_key;
							$selected_vals = isset($_GET[$get_key]) && is_array($_GET[$get_key]) ? $_GET[$get_key] : array();
						?>
						<div style="flex: 1 1 250px; min-width: 250px;">
							<label style="display: block; font-weight: 600; margin-bottom: 6px; color: #50575e;">
								<?php echo esc_html($field['label']); ?>
							</label>
							<select name="<?php echo esc_attr($get_key); ?>[]" multiple="multiple" class="sz-select2" style="width: 100%;" data-placeholder="Válassz...">
								<?php foreach ( $options as $val => $lbl ) : ?>
									<option value="<?php echo esc_attr($val); ?>" <?php echo in_array($val, $selected_vals) ? 'selected' : ''; ?>>
										<?php echo esc_html($lbl); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>
						<?php endforeach; ?>
					</div>
					
					<div style="display: flex; gap: 10px; border-top: 1px solid #f0f0f1; padding-top: 15px;">
						<button type="submit" class="button button-primary">Szűrés Alkalmazása</button>
						<a href="edit.php?post_type=sz_course" class="button">Összes Szűrő Törlése</a>
					</div>
				</form>
			</div>
		</div>

		<script>
			jQuery(document).ready(function($) {
				let screenMetaLinks = $('#screen-meta-links');
				if (!screenMetaLinks.length) {
					$('.wrap').before('<div id="screen-meta-links"></div>');
					screenMetaLinks = $('#screen-meta-links');
				}
				
				let screenMeta = $('#screen-meta');
				if (!screenMeta.length) {
					$('.wrap').before('<div id="screen-meta"></div>');
					screenMeta = $('#screen-meta');
				}

				screenMetaLinks.append(
					'<div class="hide-if-no-js screen-meta-toggle" id="sz-filter-link-wrap">' +
					'<button type="button" id="sz-filter-toggle-btn" class="button show-settings" aria-expanded="false" style="border-radius: 0 0 4px 4px;">Képzés Szűrők</button>' +
					'</div>'
				);

				const panelWrap = $('#sz-filter-panel-wrapper');
				$('.wrap').prepend(panelWrap);

				$(document).on('click', '#sz-filter-toggle-btn', function(e) {
					e.preventDefault();
					panelWrap.slideToggle('fast', function() {
						const isVisible = panelWrap.is(':visible');
						$('#sz-filter-toggle-btn').attr('aria-expanded', isVisible);
					});
				});

				if ($.fn.select2) {
					$('.sz-select2').select2({
						allowClear: true,
						language: {
							noResults: function() { return "Nincs találat"; }
						}
					});
				}
			});
		</script>
		<style>
			#screen-options-link-wrap { display: none !important; }
			.select2-container--default .select2-selection--multiple { border-color: #8c8f94; border-radius: 3px; min-height: 32px; padding-bottom: 2px; }
			.select2-container--default.select2-container--focus .select2-selection--multiple { border-color: #2271b1; box-shadow: 0 0 0 1px #2271b1; }
			.select2-container--default .select2-selection--multiple .select2-selection__choice { background-color: #f0f0f1; border: 1px solid #c3c4c7; border-radius: 3px; color: #3c434a; margin-top: 6px; }
			.select2-container--default .select2-selection--multiple .select2-selection__choice__remove { color: #d63638; border-right-color: #c3c4c7; }
			.select2-container--default .select2-selection--multiple .select2-selection__choice__remove:hover { background-color: #fbeaea; color: #d63638; }
			.select2-dropdown { border-color: #2271b1; }
			#sz-filter-toggle-btn { background: #f0f6fc; color: #2271b1; border-color: #2271b1; font-weight: 600; }
			#sz-filter-toggle-btn[aria-expanded="true"] { background: #2271b1; color: #fff; border-color: #2271b1; }
		</style>
		<?php
	}

	public function filter_courses_by_permissions( $query ) {
		if ( is_admin() && $query->is_main_query() && $query->get( 'post_type' ) === 'sz_course' ) {
			
			$perms = json_decode( get_option('szeducate_client_permissions', '{}'), true );
			$schema = json_decode( get_option( 'szeducate_local_schema', '[]' ), true );
			
			$active_filters = array();
			$processed_keys = array(); 
			
			if ( is_array( $schema ) ) {
				foreach ( $schema as $group ) {
					if ( empty( $group['fields'] ) ) continue;
					foreach ( $group['fields'] as $field ) {
						if ( in_array( $field['key'], $processed_keys ) ) continue; 
						$processed_keys[] = $field['key'];
						
						$get_key = 'szf_' . $field['key'];
						if ( !empty($field['is_filterable']) && isset($_GET[$get_key]) && is_array($_GET[$get_key]) ) {
							$clean_vals = array_filter(array_map('sanitize_text_field', $_GET[$get_key]));
							if ( !empty($clean_vals) ) {
								$active_filters[$field['key']] = $clean_vals;
							}
						}
					}
				}
			}

			$all_courses = self::get_cached_courses_data();

			$allowed_ids = array();
			foreach ( $all_courses as $c ) {
				$data = json_decode( $c['course_data'], true );
				if ( ! is_array($data) ) $data = array();

				$has_permission = true;
				$has_permission = $this->evaluate_conditions( self::get_local_conditions(), $data );

				$matches_filters = true;
				if ( $has_permission && !empty($active_filters) ) {
					foreach ( $active_filters as $f_key => $f_vals ) {
						$actual_val = isset($data[$f_key]) ? $data[$f_key] : '';
						
						if ( is_bool($actual_val) ) {
							$actual_val = $actual_val ? 'true' : 'false';
						}

						$actual_array = is_array($actual_val) ? $actual_val : explode(';', (string)$actual_val);
						$actual_array = array_map('trim', $actual_array);
						
						$intersection = array_intersect($f_vals, $actual_array);
						if ( empty($intersection) ) {
							$matches_filters = false;
							break; 
						}
					}
				}

				if ( $has_permission && $matches_filters ) {
					$allowed_ids[] = intval( $c['local_post_id'] );
				}
			}

			if ( empty( $allowed_ids ) ) {
				$query->set( 'post__in', array( 0 ) );
			} else {
				$query->set( 'post__in', $allowed_ids );
			}
		}
	}

	public function add_custom_bulk_actions( $bulk_actions ) {
		unset($bulk_actions['trash']);
		unset($bulk_actions['delete']);

		// Ugyanazon okból, mint a sor-műveletnél (remove_duplicate_action): egy tömeges
		// duplikálás is a Hub-tól teljesen független, "árva" bejegyzéseket hozna létre.
		foreach ( $bulk_actions as $key => $label ) {
			if ( stripos( $key, 'duplicate' ) !== false || stripos( wp_strip_all_tags( $label ), 'duplicate' ) !== false || stripos( wp_strip_all_tags( $label ), 'duplik' ) !== false ) {
				unset( $bulk_actions[ $key ] );
			}
		}

		$perms = json_decode( get_option('szeducate_client_permissions', '{}'), true );
		$actions = isset($perms['actions']) ? $perms['actions'] : array();

		$bulk_actions['szeducate_activate'] = 'Tömeges Aktiválás (Határidővel is)';
		$bulk_actions['szeducate_deactivate'] = 'Tömeges Inaktiválás';
		// A Publikusság (public mező) külön a státusztól: ez dönti el, hogy a listázó
		// widgetek (Láthatóság kapcsoló = public) megjelenítik-e a Képzést.
		$bulk_actions['szeducate_make_public']    = 'Tömeges Publikussá tétel';
		$bulk_actions['szeducate_make_nonpublic'] = 'Tömeges Publikusság visszavonása';

		$can_delete = isset($actions['delete']) ? (bool) $actions['delete'] : true;

		if ( $can_delete && current_user_can('edit_sz_courses') ) {
			$bulk_actions['szeducate_delete'] = 'Végleges Törlés (A Hubról is)';
		}

		return $bulk_actions;
	}

	// A listanézetben minden látható Képzés post ID-ját egyetlen kéréssel ellenőrzi
	// (proxyzva a Hub-on át), és a WordPress saját "valaki más szerkeszti épp" jelzéséhez
	// hasonló, azzal összhangban lévő stílusban jelöli meg a lezárt sorokat. NEM szerez
	// zárat - csak megmutatja, ha valaki már tartja.
	public function render_lock_status_script() {
		global $typenow;
		if ( $typenow !== 'sz_course' ) return;
		?>
		<style>
			.szeducate-locked-info { margin-top: 4px; }
			.szeducate-locked-info .dashicons-lock {
				font-size: 16px; width: 16px; height: 16px;
				color: #d63638; vertical-align: text-bottom;
			}
			.szeducate-locked-info .locked-text {
				font-size: 12px; font-style: italic; color: #666; margin-left: 2px;
			}
		</style>
		<script type="text/javascript">
			document.addEventListener('DOMContentLoaded', function () {
				var rows = document.querySelectorAll('#the-list tr[id^="post-"]');
				if (!rows.length) return;

				var rowByPostId = {};
				var postIds = [];
				rows.forEach(function (row) {
					var id = parseInt(row.id.replace('post-', ''), 10);
					if (id) {
						postIds.push(id);
						rowByPostId[id] = row;
					}
				});
				if (!postIds.length) return;

				fetch('<?php echo esc_url_raw( rest_url( 'szeducate/v1/client/course-locks-status' ) ); ?>', {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': '<?php echo wp_create_nonce( 'wp_rest' ); ?>',
					},
					body: JSON.stringify({ post_ids: postIds }),
				})
					.then(function (res) { return res.json(); })
					.then(function (data) {
						if (!data || !data.locks) return;
						Object.keys(data.locks).forEach(function (postId) {
							var lock = data.locks[postId];
							var row = rowByPostId[postId];
							if (!row || !lock) return;

							var titleLink = row.querySelector('.row-title');
							if (!titleLink) return;

							var icon = document.createElement('span');
							icon.className = 'dashicons dashicons-lock';
							icon.setAttribute('aria-hidden', 'true');

							var text = document.createElement('span');
							text.className = 'locked-text';
							text.textContent = (lock.locked_by_user || 'Valaki') + ' szerkeszti éppen (' + (lock.locked_by_client || '?') + ')';

							var info = document.createElement('div');
							info.className = 'szeducate-locked-info';
							info.appendChild(icon);
							info.appendChild(text);

							titleLink.insertAdjacentElement('afterend', info);
						});
					})
					.catch(function () {});
			});
		</script>
		<?php
	}

	public function bulk_admin_footer_js() {
		global $typenow;
		if ( $typenow !== 'sz_course' ) return;
		?>
		<div id="szeducate-bulk-date-modal" style="display:none; position:fixed; z-index:99999; left:0; top:0; width:100%; height:100%; background:rgba(0,0,0,0.6); align-items:center; justify-content:center;">
			<div style="background:#fff; padding:30px; width:400px; max-width:90%; border-radius:8px; box-shadow:0 5px 15px rgba(0,0,0,0.3);">
				<h3 style="margin-top:0;">Tömeges Aktiválás</h3>
				<p style="color:#666; font-size:13px; margin-bottom:20px;">
					Kérlek, válaszd ki a naptárból az aktiválás határidejét.<br>
					<strong>Tipp:</strong> Ha határozatlan ideig lesz aktív, hagyd üresen a mezőt!
				</p>
				<input type="date" id="szeducate-bulk-expiry-date" style="width:100%; padding:8px; border:1px solid #8c8f94; border-radius:4px; margin-bottom:20px;">
				<div style="display:flex; justify-content:flex-end; gap:10px;">
					<button type="button" class="button" id="szeducate-bulk-cancel">Mégse</button>
					<button type="button" class="button button-primary" id="szeducate-bulk-confirm">Aktiválás Végrehajtása</button>
				</div>
			</div>
		</div>

		<script type="text/javascript">
			document.addEventListener('DOMContentLoaded', function() {
				const modal = document.getElementById('szeducate-bulk-date-modal');
				const dateInput = document.getElementById('szeducate-bulk-expiry-date');
				const btnConfirm = document.getElementById('szeducate-bulk-confirm');
				const btnCancel = document.getElementById('szeducate-bulk-cancel');
				
				let currentPostIds = [];
				let currentAction = '';

				const todayStr = new Date().toLocaleDateString('en-CA'); 
				dateInput.setAttribute('min', todayStr);

				btnCancel.addEventListener('click', () => {
					modal.style.display = 'none';
					currentPostIds = [];
					currentAction = '';
				});

				btnConfirm.addEventListener('click', () => {
					const dateVal = dateInput.value;

					if (dateVal !== '') {
						const selectedDate = new Date(dateVal);
						const now = new Date(todayStr); 
						
						if (selectedDate < now) {
							alert('Hiba: A határidő nem lehet a múltban!');
							dateInput.focus();
							return;
						}
					}

					modal.style.display = 'none';
					executeBulkAction(currentAction, dateVal, currentPostIds);
				});

				const executeBulkAction = (action, dateVal, postIds) => {
					document.body.style.cursor = 'wait';

					const data = new URLSearchParams();
					data.append('action', 'szeducate_process_bulk_status');
					data.append('bulk_action', action);
					data.append('expiry_date', dateVal.trim());
					data.append('post_ids', JSON.stringify(postIds));
					data.append('_ajax_nonce', '<?php echo wp_create_nonce("szeducate_bulk_nonce"); ?>');

					fetch(ajaxurl, {
						method: 'POST',
						body: data
					}).then(res => res.json()).then(response => {
						if (response.success) {
							alert(response.data);
							location.reload();
						} else {
							alert('Hiba: ' + response.data);
							document.body.style.cursor = 'default';
						}
					}).catch(() => {
						alert('Hálózati hiba történt a kommunikáció során.');
						document.body.style.cursor = 'default';
					});
				};

				const handleBulkAction = (e, selectId) => {
					const select = document.getElementById(selectId);
					if (!select) return;
					const action = select.value;

					if ( action === 'szeducate_activate' || action === 'szeducate_deactivate' || action === 'szeducate_delete' || action === 'szeducate_make_public' || action === 'szeducate_make_nonpublic' ) {
						e.preventDefault();
						
						const checked = document.querySelectorAll('input[name="post[]"]:checked');
						if (checked.length === 0) {
							alert('Kérlek válassz ki legalább egy képzést!');
							return;
						}

						currentPostIds = Array.from(checked).map(cb => cb.value);
						currentAction = action;

						if ( action === 'szeducate_activate' ) {
							dateInput.value = ''; 
							modal.style.display = 'flex'; 
						} else if ( action === 'szeducate_make_public' ) {
								if (confirm('Biztosan publikussá teszed a kijelölt ' + currentPostIds.length + ' képzést? A listázó widgetekben azonnal megjelennek.')) {
									executeBulkAction(action, '', currentPostIds);
								}
							} else if ( action === 'szeducate_make_nonpublic' ) {
								if (confirm('Biztosan visszavonod a kijelölt ' + currentPostIds.length + ' képzés publikusságát? A listázó widgetekből eltűnnek.')) {
									executeBulkAction(action, '', currentPostIds);
								}
							} else if ( action === 'szeducate_delete' ) {
							if (confirm('FIGYELEM! Biztosan VÉGLEGESEN törlöd a kijelölt képzéseket? Ez a művelet a Hubról is visszavonhatatlanul letörli őket!')) {
								executeBulkAction(action, '', currentPostIds);
							}
						} else {
							if (confirm('Biztosan inaktiválod a kijelölt képzéseket?')) {
								executeBulkAction(action, '', currentPostIds);
							}
						}
					}
				};

				const btnTop = document.getElementById('doaction');
				const btnBottom = document.getElementById('doaction2');
				if (btnTop) btnTop.addEventListener('click', (e) => handleBulkAction(e, 'bulk-action-selector-top'));
				if (btnBottom) btnBottom.addEventListener('click', (e) => handleBulkAction(e, 'bulk-action-selector-bottom'));
			});
		</script>
		<?php
	}

	public function ajax_process_bulk_status() {
		check_ajax_referer( 'szeducate_bulk_nonce' );
		
		if ( ! current_user_can( 'edit_sz_courses' ) && ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Nincs jogosultságod.' );

		$bulk_action = isset($_POST['bulk_action']) ? sanitize_text_field($_POST['bulk_action']) : '';
		$expiry_date = isset($_POST['expiry_date']) ? sanitize_text_field($_POST['expiry_date']) : '';
		$post_ids_json = isset($_POST['post_ids']) ? wp_unslash($_POST['post_ids']) : '[]';
		$post_ids = json_decode($post_ids_json, true);

		if ( empty($post_ids) || ! is_array($post_ids) ) {
			wp_send_json_error( 'Nincsenek kijelölt elemek.' );
		}

		if ( $bulk_action === 'szeducate_delete' ) {
			$deleted_count = 0;
			foreach ( $post_ids as $pid ) {
				wp_delete_post( intval($pid), true ); 
				$deleted_count++;
			}
			wp_send_json_success( "Sikeresen véglegesen törölve: $deleted_count db képzés." );
			return; 
		}

		global $wpdb;
		$table_name = $wpdb->prefix . 'szeducate_courses_data';

		// Publikusság: csak a public mezőt írjuk (JSON-logikai érték, mint a React szerkesztőben),
		// az állapotot / határidőt nem érintjük. Ugyanúgy a Hub felé is szinkronizáljuk.
		if ( $bulk_action === 'szeducate_make_public' || $bulk_action === 'szeducate_make_nonpublic' ) {
			$public_val    = ( $bulk_action === 'szeducate_make_public' );
			$updated_count = 0;

			foreach ( $post_ids as $pid ) {
				$post_id = intval( $pid );
				if ( $post_id <= 0 || get_post_type( $post_id ) !== 'sz_course' ) continue;

				$course = $wpdb->get_row( $wpdb->prepare( "SELECT id, course_data FROM $table_name WHERE local_post_id = %d", $post_id ), ARRAY_A );
				if ( ! $course ) continue;

				$data = json_decode( $course['course_data'], true );
				if ( ! is_array( $data ) ) $data = array();
				$data['public'] = $public_val;

				$wpdb->update(
					$table_name,
					array( 'course_data' => wp_json_encode( $data, JSON_UNESCAPED_UNICODE ) ),
					array( 'id' => $course['id'] )
				);

				wp_schedule_single_event( time(), 'szeducate_background_sync', array( $post_id ) );
				$updated_count++;
			}

			// A listázó widgetek / keresők gyorsítótára (5 perces transient) ne mutasson régi adatot.
			self::invalidate_courses_cache();

			wp_send_json_success( "Sikeresen módosítva: $updated_count db képzés publikussága (" . ( $public_val ? 'Igen' : 'Nem' ) . ")." );
		}

		$status_val = ($bulk_action === 'szeducate_activate') ? 'Aktív' : 'Inaktív';
		$updated_count = 0;

		foreach ( $post_ids as $pid ) {
			$post_id = intval($pid);
			$course = $wpdb->get_row( $wpdb->prepare( "SELECT id, course_data FROM $table_name WHERE local_post_id = %d", $post_id ), ARRAY_A );
			
			if ( $course ) {
				$data = json_decode( $course['course_data'], true );
				if ( ! is_array($data) ) $data = array();

				$data['meghirdetes_allapota'] = $status_val;
				
				// A séma szerinti `inaktiv_ettol` mezőbe írunk (lásd EXPIRY_DATE_KEYS), a régi
				// `passziv_ettol` kulcsot pedig kiürítjük, hogy ne maradjon ellentmondó dátum.
				$data['inaktiv_ettol'] = ( $bulk_action === 'szeducate_activate' ) ? $expiry_date : '';
				if ( isset( $data['passziv_ettol'] ) ) {
					$data['passziv_ettol'] = '';
				}

				$wpdb->update(
					$table_name,
					array( 'course_data' => wp_json_encode( $data, JSON_UNESCAPED_UNICODE ) ),
					array( 'id' => $course['id'] )
				);

				wp_schedule_single_event( time(), 'szeducate_background_sync', array( $post_id ) );
				$updated_count++;
			}
		}

		wp_send_json_success( "Sikeresen módosítva: $updated_count db képzés állapota." );
	}

	public function remove_add_new_menu() {
		$perms = json_decode( get_option('szeducate_client_permissions', '{}'), true );
		$actions = isset($perms['actions']) ? $perms['actions'] : array();
		if ( isset($actions['create']) && !$actions['create'] ) {
			remove_submenu_page( 'edit.php?post_type=sz_course', 'post-new.php?post_type=sz_course' );
		}
	}

	public function modify_list_actions( $actions, $post ) {
		if ( $post->post_type === 'sz_course' ) {
			$perms = json_decode( get_option('szeducate_client_permissions', '{}'), true );
			$perm_actions = isset($perms['actions']) ? $perms['actions'] : array();
			
			unset( $actions['inline hide-if-no-js'] ); 
			unset( $actions['view'] ); 
			unset( $actions['trash'] ); 
			
			if ( isset($perm_actions['edit']) && !$perm_actions['edit'] ) {
				if ( isset( $actions['edit'] ) ) {
					$actions['edit'] = preg_replace( '/>Szerkesztés</', '>Csak olvasható<', $actions['edit'] );
				}
			}

			$can_delete = isset($perm_actions['delete']) ? (bool) $perm_actions['delete'] : true;

			if ( ! $can_delete ) {
				unset( $actions['delete'] );
			} else {
				if ( current_user_can( 'delete_sz_course', $post->ID ) ) {
					$delete_url = wp_nonce_url( admin_url( 'post.php?post=' . $post->ID . '&action=delete' ), 'delete-post_' . $post->ID );
					$actions['delete'] = sprintf(
						'<a href="%s" class="submitdelete" style="color: #d63638;" onclick="return confirm(\'%s\');">%s</a>',
						$delete_url,
						'Biztosan véglegesen törölni akarod? Ez a művelet a Hub-ról is eltünteti a képzést!',
						'Végleges törlés'
					);
				}
			}
		}
		return $actions;
	}

	// A "Duplicate Page" (mndpsingh287) és hasonló bővítmények sor-műveleteinek eltávolítása
	// a Képzéseknél. Egy ilyen duplikálás a SZEducate saját mentési folyamatát teljesen
	// megkerülve hoz létre egy nyers WordPress-másolatot - nincs sora az egyedi adattáblában,
	// nincs hub_id-je, a Hub sosem szerez tudomást róla -, ami miatt a Képzések listája
	// (lásd filter_courses_by_permissions) automatikusan el is rejti, gyakorlatilag
	// megtalálhatatlanná és feleslegessé téve. A pontos kulcsnevet ('duplicate') ismerjük a
	// pluginból, de tartalék-ellenőrzésként szöveg alapján is eltávolítunk minden egyezőt,
	// hogy egy másik verzió vagy egy másik hasonló plugin se tudja visszacsempészni.
	public function remove_duplicate_action( $actions, $post ) {
		if ( $post->post_type === 'sz_course' ) {
			unset( $actions['duplicate'] );

			foreach ( $actions as $key => $html ) {
				$label = wp_strip_all_tags( $html );
				if ( stripos( $key, 'duplicate' ) !== false || stripos( $label, 'duplicate' ) !== false || stripos( $label, 'duplik' ) !== false ) {
					unset( $actions[ $key ] );
				}
			}
		}
		return $actions;
	}

	public function disable_gutenberg( $current_status, $post_type ) {
		return ( $post_type === 'sz_course' ) ? false : $current_status;
	}

	public function register_course_cpt() {
		$args = array(
			'labels'             => array(
				'name'          => 'Képzések',
				'singular_name' => 'Képzés',
				'menu_name'     => 'Képzések',
				'add_new'       => 'Új Képzés',
				'all_items'     => 'Minden Képzés',
			),
			'public'             => true,
			'show_ui'            => true,
			'rewrite'            => array( 'slug' => 'kepzes' ),
			'has_archive'        => true,
			'menu_icon'          => 'dashicons-welcome-learn-more',
			'show_in_rest'       => true, 
			'supports'           => array( 'title' ), 
			'capability_type'    => array( 'sz_course', 'sz_courses' ),
			'map_meta_cap'       => true,
		);
		register_post_type( 'sz_course', $args );
	}

	// Az összes Képzés (local_post_id, title, course_data) rövid ideig gyorsítótárazott
	// listája. Több különböző funkció (publikus keresés, publikus lista widget, admin
	// szűrőpanel, jogosultság szerinti szűrés) korábban egymástól függetlenül futtatta le
	// UGYANAZT a teljes tábla-beolvasást minden egyes kérésnél/oldalbetöltésnél - innentől
	// egyet olvasunk be, és csak akkor frissítjük, ha tényleg változott valami.
	public static function get_cached_courses_data() {
		$cached = get_transient( 'szeducate_courses_cache' );
		if ( is_array( $cached ) ) return $cached;

		global $wpdb;
		$table_name = $wpdb->prefix . 'szeducate_courses_data';
		$rows = $wpdb->get_results( "SELECT local_post_id, title, course_data FROM $table_name", ARRAY_A );

		set_transient( 'szeducate_courses_cache', $rows, 5 * MINUTE_IN_SECONDS );
		return $rows;
	}

	public static function invalidate_courses_cache() {
		delete_transient( 'szeducate_courses_cache' );
	}

	private static $local_conditions_memo = false;

	// A Hubtól kapott (szeducate_client_permissions) feltételek ezen a kliensen.
	//  - array() / üres szabálylista : nincs korlátozás (pl. a Hub oldala, vagy még nem szinkronizált kliens)
	//  - null                        : sérült érték -> a kiértékelő TILT, a kliens semmit nem mutat
	public static function get_local_conditions() {
		if ( self::$local_conditions_memo === false ) {
			self::$local_conditions_memo = SZEducate_Conditions::from_permissions( get_option( 'szeducate_client_permissions', '' ) );
		}
		return self::$local_conditions_memo;
	}

	public static function reset_local_conditions_cache() {
		self::$local_conditions_memo = false;
	}

	// A gyorsítótárazott képzés-lista CSAK a kliensnek engedélyezett képzésekkel. A látogatói
	// felületek (Szaklista, kereső) ezt használják: egy korábban lekerült, de azóta kikerült
	// képzés (amit a Hub nem vont vissza) így sem jelenik meg.
	public static function get_permitted_courses_data() {
		$rows       = self::get_cached_courses_data();
		$conditions = self::get_local_conditions();

		if ( $conditions !== null && empty( $conditions['rules'] ) ) {
			return $rows;
		}

		$permitted = array();
		foreach ( $rows as $row ) {
			$data = json_decode( $row['course_data'], true );
			if ( SZEducate_Conditions::permits( $conditions, is_array( $data ) ? $data : array() ) ) {
				$permitted[] = $row;
			}
		}
		return $permitted;
	}

	public static function is_post_permitted( $post_id ) {
		$conditions = self::get_local_conditions();
		if ( $conditions !== null && empty( $conditions['rules'] ) ) {
			return true;
		}

		$data = self::get_course_data_for_post( $post_id );
		return SZEducate_Conditions::permits( $conditions, is_array( $data ) ? $data : array() );
	}

	// Nem engedélyezett képzés egyedi oldala a látogatónak 404 (a szerkesztők láthatják).
	public function block_unpermitted_course_page() {
		if ( ! is_singular( 'sz_course' ) || current_user_can( 'edit_sz_courses' ) ) {
			return;
		}
		if ( self::is_post_permitted( get_queried_object_id() ) ) {
			return;
		}

		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	private static $course_data_request_cache = array();

	// Egyetlen Képzés dekódolt course_data tömbje, KÉRÉSENKÉNT (nem a fenti transienthez
	// hasonlóan percekig) memoizálva. Ez a Widgetek (Linkek, Kulcsszavak, Státusz), a
	// Dynamic Tag és a láthatósági szűrő közös forrása - egyetlen oldalbetöltésen belül
	// ugyanahhoz a post_id-hoz korábban ezek MIND külön-külön lekérdezték a táblát, akár
	// 4-5 azonos SELECT-et is kiváltva egyetlen Képzés oldalán.
	public static function get_course_data_for_post( $post_id ) {
		$post_id = intval( $post_id );
		if ( ! $post_id ) return null;
		if ( array_key_exists( $post_id, self::$course_data_request_cache ) ) {
			return self::$course_data_request_cache[ $post_id ];
		}

		global $wpdb;
		$table_name = $wpdb->prefix . 'szeducate_courses_data';
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT course_data FROM $table_name WHERE local_post_id = %d LIMIT 1", $post_id ), ARRAY_A );

		$data = null;
		if ( $row ) {
			$decoded = json_decode( $row['course_data'], true );
			$data = is_array( $decoded ) ? $decoded : null;
		}

		self::$course_data_request_cache[ $post_id ] = $data;
		return $data;
	}

	// Azon 'sz_course' bejegyzések ID-jai, amik már NEM tartoznak egyetlen sorhoz sem a
	// wp_szeducate_courses_data táblában (pl. sikertelen cím-párosítás miatt egy korábbi
	// szinkronizáció/visszaállítás során új bejegyzést hozott létre a régi helyett).
	public function get_orphaned_course_post_ids() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'szeducate_courses_data';

		if ( $wpdb->get_var( "SHOW TABLES LIKE '{$table_name}'" ) != $table_name ) return array();

		$linked_post_ids = $wpdb->get_col( "SELECT local_post_id FROM {$table_name} WHERE local_post_id IS NOT NULL AND local_post_id != 0" );
		$linked_post_ids = array_map( 'intval', $linked_post_ids );

		$all_course_post_ids = get_posts( array(
			'post_type'      => 'sz_course',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		) );

		return array_values( array_diff( $all_course_post_ids, $linked_post_ids ) );
	}

	public function register_dynamic_taxonomies() {
		$schema_json = get_option( 'szeducate_local_schema', '[]' );
		$schema = json_decode( $schema_json, true );

		if ( is_array( $schema ) ) {
			foreach ( $schema as $group ) {
				if ( ! empty( $group['fields'] ) && is_array( $group['fields'] ) ) {
					foreach ( $group['fields'] as $field ) {
						if ( ! empty( $field['is_taxonomy'] ) && $field['is_taxonomy'] ) {
							$tax_slug = 'sz_' . preg_replace( '/[^a-z0-9_]/', '', strtolower( $field['key'] ) );
							$rewrite_slug = sanitize_title( $field['label'] ); 

							register_taxonomy( $tax_slug, 'sz_course', array(
								'label'             => $field['label'],
								'hierarchical'      => true,
								'public'            => true,
								'show_ui'           => false, 
								'show_in_rest'      => false,
								'rewrite'           => array( 'slug' => $rewrite_slug ),
							) );
						}
					}
				}
			}
		}
	}

	private function evaluate_conditions( $conditions, $course_data ) {
		return SZEducate_Conditions::permits( $conditions, $course_data );
	}

	public function clean_admin_ui() {
		global $typenow, $pagenow;
		if ( $typenow === 'sz_course' && in_array( $pagenow, array( 'post.php', 'post-new.php' ) ) ) {
			
			$perms = json_decode( get_option('szeducate_client_permissions', '{}'), true );
			$actions = isset($perms['actions']) ? $perms['actions'] : array();
			
			$hide_create = ( isset($actions['create']) && !$actions['create'] );
			$hide_delete = ( isset($actions['delete']) && !$actions['delete'] );

			$css = '<style>';
			if ( $hide_create ) {
				$css .= '.page-title-action, #wp-admin-bar-new-sz_course { display: none !important; } ';
			}
			if ( $hide_delete ) {
				$css .= '.submitdelete, .row-actions .trash { display: none !important; } ';
			}
			$css .= '
				#titlediv, 
				#postdivrich,
				#submitdiv,
				.meta-box-sortables,
				#postbox-container-1, 
				#postbox-container-2, 
				.wrap > h1, 
				.notice, 
				#lost-connection-notice, 
				#local-storage-notice {
					display: none !important;
				}
				#szeducate-react-root {
					margin-top: 20px;
					max-width: 1200px;
					display: block !important;
				}
			</style>';
			echo $css;
		}
	}

	public function enqueue_react_app( $hook ) {
		global $typenow, $wpdb;
		
		if ( ( $hook === 'post.php' || $hook === 'post-new.php' ) && $typenow === 'sz_course' ) {
			
			wp_enqueue_media();
			wp_enqueue_editor();
			
			$asset_file = SZEDUCATE_PLUGIN_DIR . 'build/index.asset.php';
			if ( file_exists( $asset_file ) ) {
				$assets = require $asset_file;
				wp_enqueue_script(
					'szeducate-react-app',
					SZEDUCATE_PLUGIN_URL . 'build/index.js',
					$assets['dependencies'],
					$assets['version'],
					true
				);
				
				$post_id = get_the_ID();
				$existing_title = '';
				$existing_data = new stdClass();
				$current_wp_user = wp_get_current_user();
				$current_user_label = $current_wp_user->display_name ? $current_wp_user->display_name : $current_wp_user->user_login;

				if ( $post_id ) {
					$table_name = $wpdb->prefix . 'szeducate_courses_data';
					$course_db = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_name WHERE local_post_id = %d", $post_id ), ARRAY_A );
					
					if ( $course_db ) {
						$existing_title = $course_db['title'];
						$decoded_data = json_decode( $course_db['course_data'], true );
						if ( is_array( $decoded_data ) ) {
							$existing_data = $decoded_data;
						}
					}
				}

				wp_localize_script( 'szeducate-react-app', 'szEducateData', array(
					'postId'        => $post_id,
					'nonce'         => wp_create_nonce( 'wp_rest' ),
					'restUrl'       => esc_url_raw( rest_url( 'szeducate/v1/client/course' ) ),
					'versionsUrl'   => esc_url_raw( rest_url( 'szeducate/v1/client/course-versions' ) ),
					'lockUrl'       => esc_url_raw( rest_url( 'szeducate/v1/client/course-lock' ) ),
					// A lejárt REST nonce pótlásához (core "rest-nonce" AJAX-művelet), lásd src/index.js restFetch().
					'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
					'currentUser'   => $current_user_label,
					'schema'        => json_decode( get_option( 'szeducate_local_schema', '[]' ), true ),
					'permissions'   => json_decode( get_option( 'szeducate_client_permissions', '{}' ), true ),
					'existingTitle' => $existing_title,
					'existingData'  => $existing_data
				) );
			}
		}
	}

	public function render_react_root( $post ) {
		if ( is_object( $post ) && $post->post_type === 'sz_course' ) {
			echo '<div id="szeducate-react-root"><h2>React betöltése folyamatban...</h2></div>';
		}
	}

	public function sync_course_to_hub( $local_post_id ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'szeducate_courses_data';

		$course = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_name WHERE local_post_id = %d", $local_post_id ), ARRAY_A );
		if ( ! $course ) return;

		$settings = get_option( 'szeducate_settings', array() );
		$hub_url = rtrim( $settings['hub_url'], '/' );
		$api_token = $settings['api_token'];

		if ( empty( $hub_url ) || empty( $api_token ) ) return;

		$endpoint = $hub_url . '/wp-json/szeducate/v1/hub/courses';

		$payload = array(
			'local_post_id' => $local_post_id,
			'hub_id'        => isset($course['hub_id']) ? intval($course['hub_id']) : 0,
			'title'         => $course['title'],
			'course_data'   => json_decode( $course['course_data'], true )
		);

		$response = wp_remote_post( $endpoint, array(
			'headers'     => array(
				'Authorization' => 'Bearer ' . $api_token,
				'Content-Type'  => 'application/json',
			),
			'body'        => wp_json_encode( $payload ),
			'timeout'     => 15,
			'data_format' => 'body',
		) );

		if ( is_wp_error( $response ) ) return; 

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		if ( $code === 200 || $code === 201 ) {
			$data = json_decode( $body, true );
			if ( ! empty( $data['hub_id'] ) ) {
				$wpdb->update( 
					$table_name, 
					array( 'hub_id' => intval( $data['hub_id'] ) ), 
					array( 'local_post_id' => $local_post_id ) 
				);
			}
		}
	}

	// A séma (zárolt) mezője az "Inaktiválás dátuma (ha van)", kulcsa `inaktiv_ettol`. A régi
	// `passziv_ettol` kulcsot is figyeljük: a cron korábban CSAK ezt olvasta, ezért a ténylegesen
	// megadott dátum sosem váltott ki inaktiválást (#76).
	const EXPIRY_DATE_KEYS = array( 'inaktiv_ettol', 'passziv_ettol' );

	public function process_daily_expirations() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'szeducate_courses_data';
		$courses = $wpdb->get_results( "SELECT id, local_post_id, course_data FROM $table_name", ARRAY_A );
		$today = current_time( 'Y-m-d' );
		$changed = false;

		foreach ( $courses as $course ) {
			$data = json_decode( $course['course_data'], true );
			if ( ! is_array( $data ) ) continue;

			$status = isset( $data['meghirdetes_allapota'] ) ? mb_strtolower( trim( (string) $data['meghirdetes_allapota'] ), 'UTF-8' ) : '';
			if ( $status !== 'aktív' && $status !== 'aktiv' ) continue;

			// A dátum "-tól" jellegű (a widgetek is így kezelik: ma >= dátum -> inaktív), ezért a
			// megadott napon is inaktiválunk, nem csak a következőn.
			$expired = false;
			foreach ( self::EXPIRY_DATE_KEYS as $date_key ) {
				$raw = isset( $data[ $date_key ] ) ? trim( (string) $data[ $date_key ] ) : '';
				if ( $raw === '' ) continue;
				$ts = strtotime( $raw );
				if ( $ts !== false && gmdate( 'Y-m-d', $ts ) <= $today ) {
					$expired = true;
				}
			}
			if ( ! $expired ) continue;

			$data['meghirdetes_allapota'] = 'Inaktív';
			foreach ( self::EXPIRY_DATE_KEYS as $date_key ) {
				if ( isset( $data[ $date_key ] ) ) $data[ $date_key ] = '';
			}

			$wpdb->update(
				$table_name,
				array( 'course_data' => wp_json_encode( $data, JSON_UNESCAPED_UNICODE ) ),
				array( 'id' => $course['id'] )
			);

			wp_schedule_single_event( time(), 'szeducate_background_sync', array( $course['local_post_id'] ) );
			$changed = true;
		}

		// A listázó widgetek / keresők 5 perces gyorsítótára ne mutassa tovább aktívként.
		if ( $changed ) {
			self::invalidate_courses_cache();
		}
	}

	public function register_client_endpoints() {
		register_rest_route( 'szeducate/v1/client', '/field-options', array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => array( $this, 'get_field_options_for_editor' ),
			'permission_callback' => function() {
				return current_user_can( 'edit_sz_courses' ) || current_user_can( 'manage_options' );
			}
		) );

		register_rest_route( 'szeducate/v1/client', '/search', array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => array( $this, 'ajax_search_courses' ),
			'permission_callback' => '__return_true', 
		) );
	}

	public function get_field_options_for_editor( \WP_REST_Request $request ) {
		global $wpdb;
		$key = sanitize_text_field( $request->get_param( 'key' ) );
		
		if ( empty( $key ) ) return rest_ensure_response( array() );

		$table_name = $wpdb->prefix . 'szeducate_courses_data';
		if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) != $table_name ) {
			return rest_ensure_response( array() );
		}

		$results = $wpdb->get_col( "SELECT course_data FROM $table_name" );
		
		$options = array();
		if ( $results ) {
			foreach ( $results as $json ) {
				$data = json_decode( $json, true );
				if ( isset( $data[$key] ) && ! empty( $data[$key] ) ) {
					$val = $data[$key];
					$parts = is_array( $val ) ? $val : explode( ';', (string)$val );
					foreach ( $parts as $p ) {
						$p = trim( $p );
						if ( $p !== '' && ! in_array( $p, $options ) ) {
							$options[] = $p;
						}
					}
				}
			}
		}
		
		sort( $options );
		return rest_ensure_response( $options );
	}

	public function bypass_trash_for_courses( $trash, $post ) {
		if ( $post->post_type === 'sz_course' ) {
			wp_delete_post( $post->ID, true );
			return true;
		}
		return $trash;
	}

	public function process_course_deletion( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || $post->post_type !== 'sz_course' ) return;

		if ( !empty($GLOBALS['szeducate_is_sync_deleting']) ) return;

		$perms = json_decode( get_option('szeducate_client_permissions', '{}'), true );
		$actions = isset($perms['actions']) ? $perms['actions'] : array();
		
		if ( isset($actions['delete']) && !$actions['delete'] ) {
			if ( wp_doing_ajax() ) {
				wp_send_json_error('A karod Jogosultsági Mátrixa jelenleg nem engedélyezi a képzések törlését!');
			} else {
				wp_die( '<h1>Nincs jogosultságod!</h1><p>A karod Jogosultsági Mátrixa jelenleg nem engedélyezi a képzések törlését!</p><a href="javascript:history.back()">Vissza</a>' );
			}
		}

		global $wpdb;
		$table_name = $wpdb->prefix . 'szeducate_courses_data';
		$course = $wpdb->get_row( $wpdb->prepare( "SELECT hub_id FROM $table_name WHERE local_post_id = %d", $post_id ), ARRAY_A );

		if ( $course && ! empty( $course['hub_id'] ) ) {
			$settings = get_option( 'szeducate_settings', array() );
			$hub_url = rtrim( $settings['hub_url'], '/' );
			$api_token = $settings['api_token'];

			if ( !empty( $hub_url ) && !empty( $api_token ) ) {
				$endpoint = $hub_url . '/wp-json/szeducate/v1/hub/courses/' . $course['hub_id'];
				
				$response = wp_remote_request( $endpoint, array(
					'method'      => 'DELETE',
					'headers'     => array( 'Authorization' => 'Bearer ' . $api_token ),
					'timeout'     => 15,
					'blocking'    => true, 
				) );

				if ( is_wp_error( $response ) ) {
					if ( wp_doing_ajax() ) {
						wp_send_json_error('Hálózati Hiba a Hub elérésekor!');
					} else {
						wp_die( '<h1>Hálózati Hiba</h1><p>Nem sikerült elérni a Hub szervert a törléshez! A képzést nem tudtuk törölni! (' . $response->get_error_message() . ')</p><a href="javascript:history.back()">Vissza</a>' );
					}
				}
				
				$code = wp_remote_retrieve_response_code($response);
				if ( $code !== 200 && $code !== 404 ) { 
					$body = json_decode(wp_remote_retrieve_body($response), true);
					$msg = isset($body['message']) ? $body['message'] : 'Ismeretlen hiba';
					if ( wp_doing_ajax() ) {
						wp_send_json_error('Hub Elutasítva: ' . $msg);
					} else {
						wp_die( '<h1>Hub Elutasítva</h1><p>A központi szerver elutasította a törlést, így helyben is megszakítottuk azt! Oka: ' . esc_html($msg) . '</p><a href="javascript:history.back()">Vissza</a>' );
					}
				}
			}
		}

		$wpdb->delete( $table_name, array( 'local_post_id' => $post_id ) );
		self::invalidate_courses_cache();

		global $szeducate_is_local_deleting;
		$szeducate_is_local_deleting = true;
	}

	public function ajax_search_courses( \WP_REST_Request $request ) {
		global $wpdb;
		$query = trim( sanitize_text_field( $request->get_param('q') ) );
		$query_lower = mb_strtolower( $query, 'UTF-8' );
		
		if ( empty( $query ) || mb_strlen( $query, 'UTF-8' ) < 2 ) {
			return rest_ensure_response( array() );
		}

		// Opcionális mező-szűrők az Okos Kereső widgetből (?f[kulcs]=érték). A widget
		// nyers opció-értéket küld; itt és a képzés-adaton is slug-osítunk, ugyanúgy,
		// ahogy a Szaklista widget teszi.
		$filters     = array();
		$filters_raw = $request->get_param( 'f' );
		if ( is_array( $filters_raw ) ) {
			foreach ( $filters_raw as $fk => $fv ) {
				$fk = sanitize_text_field( (string) $fk );
				$fv = is_scalar( $fv ) ? sanitize_title( (string) $fv ) : '';
				if ( $fk !== '' && $fv !== '' ) {
					$filters[ $fk ] = $fv;
				}
			}
		}

		$table_name = $wpdb->prefix . 'szeducate_courses_data';
		if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) != $table_name ) {
			return rest_ensure_response( array() );
		}

		$schema = json_decode( get_option( 'szeducate_local_schema', '[]' ), true );
		$field_labels = array();
		if ( is_array($schema) ) {
			foreach ($schema as $group) {
				if (empty($group['fields'])) continue;
				foreach ($group['fields'] as $f) {
					$field_labels[$f['key']] = $f['label'];
				}
			}
		}

		$courses = self::get_permitted_courses_data();

		$course_results = array();
		$category_results = array();

		// A "kategória-mezők" elsődlegesen a hívó Okos Kereső widgetből jönnek
		// (?ck[]=kulcs). Ez a lista dönti el, mely mezőkből lesz "mappa" javaslat,
		// és mely mezőben talált egyezés ad pont-többletet a szaknak.
		// Ha a hívó nem küld listát (régi widget-példány vagy közvetlen API-hívás),
		// a javított alapkészlet fut - a korábbi 'kepzesi_terulet' elgépelés helyett
		// az élő sémabeli 'kepzesiterulet' kulccsal.
		$allowed_category_keys = array();
		$ck_raw = $request->get_param( 'ck' );
		if ( is_array( $ck_raw ) ) {
			foreach ( $ck_raw as $ck ) {
				$ck = sanitize_text_field( (string) $ck );
				if ( $ck !== '' ) {
					$allowed_category_keys[] = $ck;
				}
			}
		}
		if ( empty( $allowed_category_keys ) ) {
			$allowed_category_keys = array( 'kepzesi_forma', 'kulcsszavak', 'kepzesiterulet', 'indulas_idoszaka', 'telephely' );
		}

		// Szűrt aloldalon (widget 'filter_*') a már szűrt dimenzióra nincs értelme
		// mappát ajánlani (redundáns, ill. a link a szűrő ellen dolgozna) - a többi
		// kategória-mező viszont maradjon (pl. BSc-aloldalon a Telephely / Indulás).
		if ( ! empty( $filters ) ) {
			$allowed_category_keys = array_values( array_diff( $allowed_category_keys, array_keys( $filters ) ) );
		}

		// Mappa-javaslatok teljes elnyomása CSAK a widget kapcsolójával
		// ('Mappa-javaslatok mutatása' = Nem -> &nocat=1). A puszta 'filter_*'
		// jelenléte 0.9.51 óta már nem nyomja el mindet (0.9.41 -> 0.9.50 tette).
		$suppress_categories = (bool) $request->get_param( 'nocat' );

		foreach ( $courses as $course ) {
			$post_id = $course['local_post_id'];
			if ( ! $post_id || get_post_status( $post_id ) !== 'publish' ) continue;

			$data = json_decode( $course['course_data'], true );
			if ( ! is_array( $data ) ) continue;

			if ( isset( $data['public'] ) && ( $data['public'] === 0 || $data['public'] === '0' || $data['public'] === false || $data['public'] === 'false' ) ) {
				continue;
			}

			// Minden megadott szűrőnek illeszkednie kell (AND). Checkbox mezők tömbként
			// vagy ';'-stringként is jöhetnek - mindkettőt kezeljük.
			if ( ! empty( $filters ) ) {
				$passes_filters = true;
				foreach ( $filters as $f_key => $f_val_slug ) {
					$actual_val = isset( $data[ $f_key ] ) ? $data[ $f_key ] : '';
					if ( is_array( $actual_val ) ) {
						if ( ! in_array( $f_val_slug, array_map( 'sanitize_title', $actual_val ), true ) ) {
							$passes_filters = false;
							break;
						}
					} else {
						$parts = array_map( 'sanitize_title', explode( ';', (string) $actual_val ) );
						if ( ! in_array( $f_val_slug, $parts, true ) && sanitize_title( (string) $actual_val ) !== $f_val_slug ) {
							$passes_filters = false;
							break;
						}
					}
				}
				if ( ! $passes_filters ) continue;
			}

			$score = 0;
			$title_lower = mb_strtolower( $course['title'], 'UTF-8' );
			
			if ( $title_lower === $query_lower ) $score += 100;
			elseif ( mb_strpos( $title_lower, $query_lower ) === 0 ) $score += 80;
			elseif ( preg_match( '/\b' . preg_quote( $query, '/' ) . '\b/iu', $course['title'] ) ) $score += 60;
			elseif ( mb_strpos( $title_lower, $query_lower ) !== false ) $score += 40;

			foreach ( $data as $key => $val ) {
				$safe_key = (string) $key;
				if ( is_bool($val) || strpos($safe_key, 'url') !== false ) continue;

				$is_category_field = in_array( $safe_key, $allowed_category_keys );

				$search_text = is_scalar($val) ? (string)$val : wp_json_encode( $val, JSON_UNESCAPED_UNICODE );
				$s_text_lower = mb_strtolower( $search_text, 'UTF-8' );

				if ( mb_strpos( $s_text_lower, $query_lower ) !== false ) {
					
					if ( $is_category_field ) {
						if ( $s_text_lower === $query_lower ) $score += 50;
						else $score += 30;
					} else {
						if ( preg_match( '/\b' . preg_quote( $query, '/' ) . '\b/iu', $search_text ) ) $score += 10;
						else $score += 5;
					}

					if ( $is_category_field && isset($field_labels[$safe_key]) ) {
						$parts = is_array($val) ? $val : explode(';', (string)$val);
						
						foreach ( $parts as $single_val ) {
							$single_val = trim((string)$single_val);
							if ( $single_val === '' ) continue;

							$single_val_lower = mb_strtolower( $single_val, 'UTF-8' );

							if ( mb_strpos( $single_val_lower, $query_lower ) !== false ) {
								$cat_hash = $safe_key . '|' . $single_val;
								if ( !isset($category_results[$cat_hash]) ) {
									$cat_score = 0;
									if ($single_val_lower === $query_lower) $cat_score = 100;
									elseif (mb_strpos($single_val_lower, $query_lower) === 0) $cat_score = 80;
									else $cat_score = 40;

									$category_results[$cat_hash] = array(
										'type'      => 'category',
										'title'     => $single_val,
										'label'     => $field_labels[$safe_key],
										'field_key' => $safe_key,
										'field_val' => $single_val,
										'score'     => $cat_score
									);
								}
							}
						}
					}
				}
			}

			if ( $score > 0 ) {
				$status = isset( $data['meghirdetes_allapota'] ) ? mb_strtolower(trim((string)$data['meghirdetes_allapota']), 'UTF-8') : '';
				$is_active = ( $status === 'aktív' || $status === 'aktiv' );

				$course_results[] = array(
					'type'      => 'course',
					'id'        => $post_id,
					'title'     => $course['title'],
					'url'       => get_permalink( $post_id ),
					'is_active' => $is_active,
					'score'     => $score
				);
			}
		}

		usort( $category_results, function($a, $b) {
			if ( $a['score'] !== $b['score'] ) return $b['score'] - $a['score'];
			return strcmp( $a['title'], $b['title'] );
		});

		usort( $course_results, function($a, $b) {
			if ( $a['score'] !== $b['score'] ) return $b['score'] - $a['score'];
			return strcmp( $a['title'], $b['title'] );
		});

		// A "mappa" javaslatokat csak a widget kapcsolója ('nocat') hagyja el
		// teljesen; a szűrt aloldal a fentebb szűkített $allowed_category_keys-en
		// keresztül csak a már-szűrt dimenziót ejti.
		$final_categories = $suppress_categories ? array() : array_slice( $category_results, 0, 3 );
		$final_courses = array_slice( $course_results, 0, 7 );

		return rest_ensure_response( array_merge( $final_categories, $final_courses ) );
	}
}