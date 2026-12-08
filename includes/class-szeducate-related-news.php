<?php
if ( ! defined( 'ABSPATH' ) && ! defined( 'SZEDUCATE_RELATED_NEWS_TEST' ) ) {
	exit;
}

// Kapcsolódó hírek: a bejegyzésekhez (post) hozzárendelhető képzések (sz_course), hogy a
// képzés oldalán (Elementor Loop Grid, Query ID: szeducate_related_news) az adott képzéshez
// tartozó hírek jelenjenek meg. A kapcsolat csak kiegészítés - a hír az általános
// hírlistában is megmarad.
//
// Tárolás: ismételhető post meta a HÍREN (kulcs: _szeducate_related_course, értéke a képzés
// post ID-ja, hírenként képzésenként egy sor). Így a "melyik hírek tartoznak a képzéshez"
// egyetlen kulcs-szűrt lekérdezés, és nincs szükség ACF-re.
class SZEducate_Related_News {

	const META_KEY   = '_szeducate_related_course';
	const NONCE      = 'szeducate_related_courses_save';
	const NONCE_FIELD = 'szeducate_related_nonce';
	const POST_FIELD = 'szeducate_related_courses';
	const QUERY_ID   = 'szeducate_related_news';

	public function init() {
		add_action( 'add_meta_boxes_post', array( $this, 'add_meta_box' ) );
		add_action( 'save_post_post', array( $this, 'save_meta_box' ), 10, 2 );
		add_action( 'elementor/query/' . self::QUERY_ID, array( $this, 'filter_loop_query' ) );
		// A képzések mindig véglegesen törlődnek (nincs kuka: lásd bypass_trash_for_courses),
		// és a szinkron újralétrehozáskor új post ID-t kap - a törölt képzés kapcsolata
		// így úgysem használható újra, ezért a végleges törléskor takarítjuk.
		add_action( 'before_delete_post', array( $this, 'cleanup_deleted_course' ) );
	}

	// ------------------------------------------------------------------
	// Tiszta logika (WordPress nélkül tesztelhető: tests/test-related-news.php)
	// ------------------------------------------------------------------

	// Az űrlapról érkező képzés-azonosítókból pozitív, egyedi egész számok (a sorrend marad).
	// Csak tisztán számjegyes érték fogadható el: a "12abc" vagy "-5" nem lesz 12 / 5.
	public static function normalize_course_ids( $raw ) {
		$out = array();
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		foreach ( $raw as $value ) {
			if ( ! is_int( $value ) && ! ( is_string( $value ) && ctype_digit( $value ) ) ) {
				continue;
			}
			$id = (int) $value;
			if ( $id > 0 ) {
				$out[ $id ] = $id;
			}
		}
		return array_values( $out );
	}

	// A mentett és az új kapcsolat-lista különbsége: mit kell hozzáadni / törölni. A meglévő,
	// változatlan sorokat nem írjuk újra (nem fut feleslegesen törlés + beszúrás).
	public static function plan_meta_changes( $existing, $wanted ) {
		// A 0 / hamis érték nem érvényes azonosító (a (array) false = [false] sem számít meglévő sornak).
		$existing = array_values( array_filter( array_map( 'intval', (array) $existing ) ) );
		$wanted   = array_values( array_filter( array_map( 'intval', (array) $wanted ) ) );
		return array(
			'add'    => array_values( array_diff( $wanted, $existing ) ),
			'delete' => array_values( array_diff( $existing, $wanted ) ),
		);
	}

	// A Loop Grid lekérdezés végső post__in listája. Üres találatnál [0] (a WP_Query a
	// post__in = [] -t figyelmen kívül hagyná, és MINDEN hírt visszaadna); a Loop Grid saját
	// "Include" listájával metszetet képez.
	public static function resolve_loop_ids( $related_ids, $existing_post_in ) {
		$ids = array_map( 'intval', (array) $related_ids );
		if ( is_array( $existing_post_in ) && ! empty( $existing_post_in ) ) {
			$ids = array_values( array_intersect( $ids, array_map( 'intval', $existing_post_in ) ) );
		}
		return ! empty( $ids ) ? $ids : array( 0 );
	}

	// ------------------------------------------------------------------
	// Lekérdezés
	// ------------------------------------------------------------------

	// A képzés ID-ja + (Polylang esetén) a fordításainak ID-i: ha a hírt a magyar képzéshez
	// kötötték, az angol képzés oldalán is megjelenhet a hír angol megfelelője (a nyelvi
	// szűrést a hírlista lekérdezése végzi). Polylang nélkül csak az adott képzés.
	public static function course_ids_with_translations( $course_id ) {
		$ids = array( (int) $course_id );
		if ( function_exists( 'pll_get_post_translations' ) ) {
			$translations = pll_get_post_translations( (int) $course_id );
			if ( is_array( $translations ) ) {
				foreach ( $translations as $tid ) {
					$ids[] = (int) $tid;
				}
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	// A képzéshez kapcsolt hírek (post ID-k), duplikáció nélkül. Árva kapcsolat (törölt
	// képzés) itt nem okoz gondot: a lekérdezés a képzés ID-jára szűr, nem a képzés létezésére.
	public static function get_related_post_ids( $course_id ) {
		global $wpdb;

		$course_ids = self::course_ids_with_translations( $course_id );
		if ( empty( $course_ids ) ) {
			return array();
		}

		// A meta_value szövegként tárolt; szövegként is hasonlítjuk (pontos egyezés).
		$placeholders = implode( ',', array_fill( 0, count( $course_ids ), '%s' ) );
		$args         = array_merge( array( self::META_KEY ), array_map( 'strval', $course_ids ) );
		// A $placeholders csak "%s,%s,..." (a darabszám a saját tömbünkből), az értékek a prepare()-en át mennek.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$sql = $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value IN ($placeholders)", $args );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- fent előkészítve; a kérésen belüli gyorsítótár a count_published()-ben van.
		return array_map( 'intval', (array) $wpdb->get_col( $sql ) );
	}

	// A jelenlegi nyelven megjelenő, publikált kapcsolt hírek száma (a láthatóság-rendszer
	// "_related_news" virtuális kulcsához). Ugyanazt a nyelvi szűrést használja, mint a
	// Loop Grid lekérdezés, hogy a "Híreink" szekció akkor tűnjön el, amikor a lista is üres lenne.
	public static function count_published( $course_id ) {
		static $cache = array();
		$course_id = (int) $course_id;
		if ( isset( $cache[ $course_id ] ) ) {
			return $cache[ $course_id ];
		}

		$count = 0;
		$ids   = self::get_related_post_ids( $course_id );
		if ( ! empty( $ids ) ) {
			$args = array(
				'post_type'           => 'post',
				'post_status'         => 'publish',
				'post__in'            => $ids,
				'posts_per_page'      => -1,
				'fields'              => 'ids',
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			);
			$lang = self::current_language();
			if ( $lang !== '' ) {
				$args['lang'] = $lang;
			}
			$query = new WP_Query( $args );
			$count = count( $query->posts );
		}

		$cache[ $course_id ] = $count;
		return $count;
	}

	private static function current_language() {
		if ( function_exists( 'pll_current_language' ) ) {
			$lang = pll_current_language();
			return is_string( $lang ) ? $lang : '';
		}
		return '';
	}

	// Elementor Loop Grid "Query ID" = szeducate_related_news. A hook a Loop Grid saját
	// WP_Query-jét kapja; az aktuális képzés (sz_course) oldalán a hozzárendelt hírekre szűkít.
	// Ha nincs aktuális képzés vagy nincs kapcsolt hír, üres találati halmaz (post__in = [0]),
	// nem pedig "minden hír".
	public function filter_loop_query( $query ) {
		if ( ! ( $query instanceof WP_Query ) ) {
			return;
		}

		$course_id = (int) get_the_ID();
		if ( $course_id <= 0 || get_post_type( $course_id ) !== 'sz_course' ) {
			$course_id = (int) get_queried_object_id();
		}

		$ids = ( $course_id > 0 && get_post_type( $course_id ) === 'sz_course' )
			? self::get_related_post_ids( $course_id )
			: array();

		$query->set( 'post__in', self::resolve_loop_ids( $ids, $query->get( 'post__in' ) ) );
		$query->set( 'ignore_sticky_posts', true );

		$lang = self::current_language();
		if ( $lang !== '' && (string) $query->get( 'lang' ) === '' ) {
			$query->set( 'lang', $lang );
		}
	}

	public function cleanup_deleted_course( $post_id ) {
		if ( get_post_type( $post_id ) !== 'sz_course' ) {
			return;
		}
		global $wpdb;
		$wpdb->delete(
			$wpdb->postmeta,
			array( 'meta_key' => self::META_KEY, 'meta_value' => (string) (int) $post_id )
		);
	}

	// ------------------------------------------------------------------
	// Meta box a bejegyzés szerkesztőben
	// ------------------------------------------------------------------

	public function add_meta_box() {
		add_meta_box(
			'szeducate_related_courses',
			'Kapcsolódó képzések',
			array( $this, 'render_meta_box' ),
			'post',
			'normal',
			'default'
		);
	}

	// Az összes képzés (cím + állapot + nyelv) a választóhoz. 361+ képzésnél egyszerűbb és
	// gyorsabb egyszer az oldalba ágyazni és böngészőben szűrni, mint AJAX-szal keresni.
	private function get_course_choices() {
		global $wpdb;
		$rows = $wpdb->get_results(
			"SELECT ID, post_title, post_status FROM {$wpdb->posts}
			 WHERE post_type = 'sz_course' AND post_status IN ('publish','draft','pending','private','future')
			 ORDER BY post_title ASC"
		);

		$out = array();
		foreach ( (array) $rows as $r ) {
			$lang = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( (int) $r->ID ) : '';
			$out[] = array(
				'id' => (int) $r->ID,
				't'  => $r->post_title !== '' ? $r->post_title : '(cím nélkül)',
				's'  => $r->post_status === 'publish' ? '' : $r->post_status,
				'l'  => is_string( $lang ) ? $lang : '',
			);
		}
		return $out;
	}

	public function render_meta_box( $post ) {
		wp_nonce_field( self::NONCE, self::NONCE_FIELD );

		$selected = array_map( 'intval', (array) get_post_meta( $post->ID, self::META_KEY, false ) );
		$payload  = array(
			'courses'  => $this->get_course_choices(),
			'selected' => array_values( array_unique( $selected ) ),
		);
		?>
		<div id="szeducate-rc" class="szeducate-rc">
			<p class="description">Azokat a képzéseket jelöld ki, amelyek oldalán ez a hír is megjelenjen. A hír az általános hírlistában továbbra is látszik.</p>
			<input type="search" class="widefat szeducate-rc__search" placeholder="Keresés a képzések nevében…" autocomplete="off" aria-label="Képzés keresése">
			<div class="szeducate-rc__results" role="list"></div>
			<div class="szeducate-rc__selected-title">Kijelölt képzések (<span class="szeducate-rc__count">0</span>)</div>
			<div class="szeducate-rc__selected" role="list"></div>
			<div class="szeducate-rc__inputs"></div>
			<script type="application/json" class="szeducate-rc__data"><?php echo wp_json_encode( $payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ); ?></script>
		</div>
		<style>
			.szeducate-rc__search{margin:8px 0}
			.szeducate-rc__results{max-height:220px;overflow:auto;border:1px solid #dcdcde;border-radius:4px;background:#fff}
			.szeducate-rc__results:empty{display:none}
			.szeducate-rc__row{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:6px 10px;border-bottom:1px solid #f0f0f1}
			.szeducate-rc__row:last-child{border-bottom:0}
			.szeducate-rc__tag{color:#8a6100;font-size:11px;margin-left:6px}
			.szeducate-rc__hint{padding:6px 10px;color:#646970;font-size:12px}
			.szeducate-rc__selected-title{margin:12px 0 6px;font-weight:600}
			.szeducate-rc__selected{display:flex;flex-wrap:wrap;gap:6px}
			.szeducate-rc__chip{display:inline-flex;align-items:center;gap:6px;padding:3px 4px 3px 10px;border:1px solid #c3c4c7;border-radius:14px;background:#f6f7f7;font-size:12px}
			.szeducate-rc__chip button{border:0;background:transparent;cursor:pointer;font-size:15px;line-height:1;padding:0 6px;color:#b32d2e}
			.szeducate-rc__chip--orphan{border-style:dashed;color:#646970}
		</style>
		<script>
		(function () {
			var root = document.getElementById('szeducate-rc');
			if (!root || root.getAttribute('data-init')) return;
			root.setAttribute('data-init', '1');

			var data = JSON.parse(root.querySelector('.szeducate-rc__data').textContent);
			var byId = {};
			data.courses.forEach(function (c) { byId[c.id] = c; });
			var selected = data.selected.slice();
			var search = root.querySelector('.szeducate-rc__search');
			var results = root.querySelector('.szeducate-rc__results');
			var chips = root.querySelector('.szeducate-rc__selected');
			var inputs = root.querySelector('.szeducate-rc__inputs');
			var count = root.querySelector('.szeducate-rc__count');
			var MAX_RESULTS = 40;

			// Ékezet- és kisbetű-független összehasonlításhoz.
			function norm(s) { return String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }
			var indexed = data.courses.map(function (c) { return { c: c, n: norm(c.t) }; });

			function label(c) {
				var span = document.createElement('span');
				span.textContent = c.t;
				var extra = [];
				if (c.l) extra.push(c.l.toUpperCase());
				if (c.s) extra.push(c.s);
				if (extra.length) {
					var tag = document.createElement('span');
					tag.className = 'szeducate-rc__tag';
					tag.textContent = '[' + extra.join(', ') + ']';
					span.appendChild(tag);
				}
				return span;
			}

			function add(id) { if (selected.indexOf(id) === -1) { selected.push(id); draw(); } }
			function remove(id) { selected = selected.filter(function (x) { return x !== id; }); draw(); }

			function drawResults() {
				results.innerHTML = '';
				var q = norm(search.value.trim());
				if (q === '') return;
				var shown = 0, total = 0;
				indexed.forEach(function (it) {
					if (selected.indexOf(it.c.id) !== -1 || it.n.indexOf(q) === -1) return;
					total++;
					if (shown >= MAX_RESULTS) return;
					shown++;
					var row = document.createElement('div');
					row.className = 'szeducate-rc__row';
					row.setAttribute('role', 'listitem');
					row.appendChild(label(it.c));
					var btn = document.createElement('button');
					btn.type = 'button';
					btn.className = 'button button-small';
					btn.textContent = 'Hozzáad';
					btn.addEventListener('click', function () { add(it.c.id); });
					row.appendChild(btn);
					results.appendChild(row);
				});
				if (total === 0) {
					var none = document.createElement('div');
					none.className = 'szeducate-rc__hint';
					none.textContent = 'Nincs találat.';
					results.appendChild(none);
				} else if (total > shown) {
					var more = document.createElement('div');
					more.className = 'szeducate-rc__hint';
					more.textContent = (total - shown) + ' további találat – pontosítsd a keresést.';
					results.appendChild(more);
				}
			}

			function draw() {
				chips.innerHTML = '';
				inputs.innerHTML = '';
				selected.forEach(function (id) {
					var c = byId[id];
					var chip = document.createElement('span');
					chip.className = 'szeducate-rc__chip' + (c ? '' : ' szeducate-rc__chip--orphan');
					chip.setAttribute('role', 'listitem');
					if (c) { chip.appendChild(label(c)); }
					else { var o = document.createElement('span'); o.textContent = '#' + id + ' (már nem létező képzés – mentéskor törlődik)'; chip.appendChild(o); }
					var x = document.createElement('button');
					x.type = 'button';
					x.setAttribute('aria-label', 'Eltávolítás');
					x.textContent = '×';
					x.addEventListener('click', function () { remove(id); });
					chip.appendChild(x);
					chips.appendChild(chip);

					var h = document.createElement('input');
					h.type = 'hidden';
					h.name = '<?php echo esc_js( self::POST_FIELD ); ?>[]';
					h.value = String(id);
					inputs.appendChild(h);
				});
				count.textContent = String(selected.length);
				drawResults();
			}

			search.addEventListener('input', drawResults);
			// Enter ne mentse el a bejegyzést a keresőmezőből.
			search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
			draw();
		})();
		</script>
		<?php
	}

	public function save_meta_box( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		// Csak akkor írunk, ha a meta box ténylegesen az űrlapon volt (nonce) - így egy gyors
		// szerkesztés / REST-mentés nem törli a kapcsolatokat.
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// A nyers érték közvetlenül nem kerül sehová: a normalize_course_ids() csak tisztán számjegyes
		// azonosítókat enged át, és a mentés előtt még létező sz_course-ra is ellenőrizzük.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw = isset( $_POST[ self::POST_FIELD ] ) && is_array( $_POST[ self::POST_FIELD ] )
			? wp_unslash( $_POST[ self::POST_FIELD ] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			: array();

		// Csak létező képzés kerülhet be (a kézzel átírt / elavult azonosítók kiszűrve).
		$new = array();
		foreach ( self::normalize_course_ids( $raw ) as $id ) {
			if ( get_post_type( $id ) === 'sz_course' ) {
				$new[] = $id;
			}
		}

		$existing = (array) get_post_meta( $post_id, self::META_KEY, false );
		$changes  = self::plan_meta_changes( $existing, $new );

		foreach ( $changes['delete'] as $id ) {
			delete_post_meta( $post_id, self::META_KEY, $id );
		}
		foreach ( $changes['add'] as $id ) {
			add_post_meta( $post_id, self::META_KEY, $id, false );
		}
	}
}
