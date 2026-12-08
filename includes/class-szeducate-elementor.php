<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SZEducate_Elementor {

	// Virtuális láthatóság-kulcs: a képzéshez kapcsolt (publikált, az aktuális nyelven látszó)
	// hírek száma. Lásd SZEducate_Related_News.
	const RELATED_NEWS_KEY = '_related_news';

	public function init() {
		add_action( 'elementor/dynamic_tags/register', array( $this, 'register_dynamic_tags' ) );
		add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );

		add_action( 'elementor/element/common/_section_style/after_section_end', array( $this, 'add_visibility_controls' ), 10, 2 );
		add_action( 'elementor/element/section/section_advanced/after_section_end', array( $this, 'add_visibility_controls' ), 10, 2 );
		add_action( 'elementor/element/column/section_advanced/after_section_end', array( $this, 'add_visibility_controls' ), 10, 2 );
		add_action( 'elementor/element/container/section_layout/after_section_end', array( $this, 'add_visibility_controls' ), 10, 2 );

		add_filter( 'elementor/frontend/widget/should_render', array( $this, 'should_render_element' ), 10, 2 );
		add_filter( 'elementor/frontend/section/should_render', array( $this, 'should_render_element' ), 10, 2 );
		add_filter( 'elementor/frontend/column/should_render', array( $this, 'should_render_element' ), 10, 2 );
		add_filter( 'elementor/frontend/container/should_render', array( $this, 'should_render_element' ), 10, 2 );

		// Atomic (V4) elemek: a fenti V3 hookok rájuk nem hatnak (nincs section/column/container
		// elemtípusuk, és a vezérlőik sem a klasszikus Controls_Stack-ből jönnek). Az atomic
		// konténerek saját elemtípus-nevet kapnak a should_render hookban; az atomic widgetek
		// 'widget' típusúak, őket a fenti widget-hook már elkapja - csak a beállítás olvasása más.
		add_filter( 'elementor/atomic-widgets/props-schema', array( $this, 'add_atomic_visibility_props' ) );
		add_filter( 'elementor/atomic-widgets/controls', array( $this, 'add_atomic_visibility_controls' ), 10, 2 );
		// Az 'e-accordion-item' (Harmonika-panel) saját elemtípus; a fül-fejléc és a tartalom együtt
		// tűnik el, így nem marad árva cím. A tabokat (e-tab / e-tab-content) szándékosan nem vesszük
		// fel: a fül és a tartalma index szerint párosított, az egyik elrejtése eltolná a párost.
		foreach ( array( 'e-div-block', 'e-flexbox', 'e-grid', 'e-accordion-item' ) as $atomic_type ) {
			add_filter( "elementor/frontend/{$atomic_type}/should_render", array( $this, 'should_render_element' ), 10, 2 );
		}

		// Az Elementor "Harmonika" widget (klasszikus 'accordion' ÉS az újabb
		// 'nested-accordion') füleit egyenként SZEducate-láthatósághoz kötő extra
		// vezérlő + a rejtett fülek szerver oldali kiszűrése a kimenetből. Generikus
		// hookot használunk, mert a két widget szakasz-azonosítói eltérnek.
		add_action( 'elementor/element/after_section_end', array( $this, 'maybe_add_accordion_item_visibility' ), 10, 3 );
		add_filter( 'elementor/widget/render_content', array( $this, 'filter_accordion_conditional_tabs' ), 10, 2 );
	}

	public function register_dynamic_tags( $dynamic_tags_manager ) {
		require_once SZEDUCATE_PLUGIN_DIR . 'includes/class-szeducate-dynamic-tag.php';
		require_once SZEDUCATE_PLUGIN_DIR . 'includes/class-szeducate-image-dynamic-tag.php';
		require_once SZEDUCATE_PLUGIN_DIR . 'includes/class-szeducate-video-dynamic-tag.php';
		require_once SZEDUCATE_PLUGIN_DIR . 'includes/class-szeducate-title-dynamic-tag.php';
		$dynamic_tags_manager->register_group( 'szeducate', array( 'title' => 'SZEducate Adatok' ) );
		$dynamic_tags_manager->register( new SZEducate_Dynamic_Tag() );
		$dynamic_tags_manager->register( new SZEducate_Image_Dynamic_Tag() );
		$dynamic_tags_manager->register( new SZEducate_Video_Dynamic_Tag() );
		$dynamic_tags_manager->register( new SZEducate_Title_Dynamic_Tag() );
	}

	public function register_widgets( $widgets_manager ) {
		require_once SZEDUCATE_PLUGIN_DIR . 'includes/widgets/class-szeducate-links-widget.php';
		require_once SZEDUCATE_PLUGIN_DIR . 'includes/widgets/class-szeducate-status-widget.php';
		require_once SZEDUCATE_PLUGIN_DIR . 'includes/widgets/class-szeducate-filter-extras.php';
		require_once SZEDUCATE_PLUGIN_DIR . 'includes/widgets/class-szeducate-listing-widget.php';
		require_once SZEDUCATE_PLUGIN_DIR . 'includes/widgets/class-szeducate-keywords-widget.php';
		require_once SZEDUCATE_PLUGIN_DIR . 'includes/widgets/class-szeducate-search-widget.php';
		require_once SZEDUCATE_PLUGIN_DIR . 'includes/widgets/class-szeducate-repeater-widget.php';
		require_once SZEDUCATE_PLUGIN_DIR . 'includes/widgets/class-szeducate-pricing-table-widget.php';
		require_once SZEDUCATE_PLUGIN_DIR . 'includes/widgets/class-szeducate-video-widget.php';
		require_once SZEDUCATE_PLUGIN_DIR . 'includes/widgets/class-szeducate-featured-widget.php';
		require_once SZEDUCATE_PLUGIN_DIR . 'includes/widgets/class-szeducate-course-cards-widget.php';

		$widgets_manager->register( new SZEducate_Search_Widget() );
		$widgets_manager->register( new SZEducate_Links_Widget() );
		$widgets_manager->register( new SZEducate_Status_Widget() );
		$widgets_manager->register( new SZEducate_Listing_Widget() );
		$widgets_manager->register( new SZEducate_Keywords_Widget() );
		$widgets_manager->register( new SZEducate_Repeater_Widget() );
		$widgets_manager->register( new SZEducate_Pricing_Table_Widget() );
		$widgets_manager->register( new SZEducate_Video_Widget() );
		$widgets_manager->register( new SZEducate_Featured_Widget() );
		$widgets_manager->register( new SZEducate_Course_Cards_Widget() );
	}

	// Séma-mezők "kulcs => Címke [kulcs]" listája a láthatóság-vezérlők legördülőihez.
	private function get_field_options() {
		// Az atomic vezérlők elemenként újraépülnek a szerkesztő betöltésekor - a ~40 KB-os
		// séma-JSON-t ne dekódoljuk újra minden elemnél.
		static $cache = null;
		if ( $cache !== null ) return $cache;

		$schema  = json_decode( get_option( 'szeducate_local_schema', '[]' ), true );
		// Virtuális kulcs: nem a képzés course_data-jában van, hanem a képzéshez rendelt
		// hírek (bejegyzések) száma - így a "Híreink" szekció eltűnhet, ha nincs kapcsolt hír.
		$options = array( self::RELATED_NEWS_KEY => 'Kapcsolódó hírek száma [' . self::RELATED_NEWS_KEY . ']' );
		if ( is_array( $schema ) ) {
			foreach ( $schema as $group ) {
				if ( empty( $group['fields'] ) || ! is_array( $group['fields'] ) ) continue;
				foreach ( $group['fields'] as $field ) {
					if ( ! isset( $field['key'] ) ) continue;
					$label = isset( $field['label'] ) ? $field['label'] : $field['key'];
					$options[ $field['key'] ] = $label . ' [' . $field['key'] . ']';
				}
			}
		}
		$cache = $options;
		return $options;
	}

	// A plugin boolean-konvenciója: üres / "0" / "false" / "hamis" / "nem" stb. = hamis.
	// Ugyanaz, mint a Szaklista szűrőpanel uf_truthy()-ja és a React szerkesztő
	// toBoolValue()-ja. Kell, mert a Kapcsoló (boolean) mező a course_data-ban
	// többféle alakban él: JSON true/false (szerkesztő), "1"/"0" (CSV/Excel import),
	// null vagy hiányzó kulcs - egyik string-egyenlőség sem fogja meg mindet.
	private function sz_is_truthy( $v ) {
		if ( is_bool( $v ) )  return $v;
		if ( is_array( $v ) ) return ! empty( $v );
		$n = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( (string) $v ), 'UTF-8' ) : strtolower( trim( (string) $v ) );
		return ! in_array( $n, array( '', '0', 'false', 'hamis', 'nem', 'no', 'n' ), true );
	}

	// Egy láthatóság-kulcs aktuális értéke. A virtuális _related_news a kapcsolt hírek
	// száma; 0 esetén üres string (hogy az "ÜRES" / "NEM ÜRES" szabály természetesen
	// működjön), egyébként a darabszám szövegként ("3" - "EGYENLŐ" / IGAZ is használható).
	private function get_rule_value( $key, $data ) {
		if ( $key === self::RELATED_NEWS_KEY ) {
			$post_id = (int) get_the_ID();
			if ( $post_id <= 0 || ! class_exists( 'SZEducate_Related_News' ) ) {
				return '';
			}
			$count = SZEducate_Related_News::count_published( $post_id );
			return $count > 0 ? (string) $count : '';
		}
		return isset( $data[ $key ] ) ? $data[ $key ] : '';
	}

	// Egy mezőérték illeszkedik-e a szabályra. (Közös a szakasz/oszlop/konténer/widget
	// láthatóság és a harmonika-fül feltételek között.)
	private function sz_rule_matches( $actual_val, $rule, $target_val ) {
		// A strukturált mezők (repeater / links) tömb-a-tömbben adatok - a JSON-alak
		// üres tömbnél tényleg üres ("[]"), kitöltöttnél nem.
		$actual_str = is_array( $actual_val ) ? wp_json_encode( $actual_val ) : (string) $actual_val;
		$is_empty   = ( trim( $actual_str ) === '' || $actual_str === '[]' || $actual_str === '{}' );

		if ( $rule === 'empty' )     return $is_empty;
		if ( $rule === 'not_empty' ) return ! $is_empty;

		// Kapcsoló (boolean) mezőhöz: érték nélküli feltétel, a truthy-konvencióval.
		if ( $rule === 'is_true' )  return $this->sz_is_truthy( $actual_val );
		if ( $rule === 'is_false' ) return ! $this->sz_is_truthy( $actual_val );

		// equals / not_equals / contains: a "Vizsgált érték" több sort is tartalmazhat,
		// soronként egy vizsgálandó értékkel, VAGY-kapcsolatban (pl. külön sorban "bsc",
		// "msc", "mikrokepzes" -> rejtsd el, ha bármelyikkel egyezik). Egyetlen sor
		// pontosan a korábbi viselkedést adja - a meglévő beállításokat nem érinti.
		// Sortörés a szeparátor (nem vessző): a forma/kategória jellegű mezők mentett
		// értékében nincs sortörés, vesszős címke viszont előfordulhat.
		$targets = preg_split( '/[\r\n]+/', (string) $target_val );
		$targets = array_values( array_filter( array_map( 'trim', $targets ), function ( $t ) { return $t !== ''; } ) );
		if ( empty( $targets ) ) {
			$targets = array( '' ); // üres "vizsgált érték" - a régi logika szerint üres stringgel hasonlítunk
		}

		switch ( $rule ) {
			case 'equals':
				foreach ( $targets as $t ) { if ( $actual_str === $t ) return true; }
				return false;
			case 'not_equals':
				foreach ( $targets as $t ) { if ( $actual_str === $t ) return false; }
				return true;
			case 'contains':
				foreach ( $targets as $t ) { if ( $t !== '' && strpos( $actual_str, $t ) !== false ) return true; }
				return false;
		}
		return false;
	}

	public function add_visibility_controls( $element, $args ) {
		$options = $this->get_field_options();

		$element->start_controls_section(
			'szeducate_visibility_section',
			array(
				'label' => 'SZEducate Láthatóság',
				'tab'   => \Elementor\Controls_Manager::TAB_ADVANCED,
			)
		);

		$element->add_control(
			'szeducate_hide_if_empty_keys',
			array(
				'label'    => 'Vizsgált mezők:',
				'type'     => \Elementor\Controls_Manager::SELECT2,
				'multiple' => true,
				'options'  => $options,
				'default'  => array(),
			)
		);

		$element->add_control(
			'szeducate_hide_rule',
			array(
				'label'     => 'Feltétel (Akkor rejti el, ha...)',
				'type'      => \Elementor\Controls_Manager::SELECT,
				'options'   => array(
					'empty'      => 'A mező ÜRES',
					'not_empty'  => 'A mező NEM ÜRES',
					'is_true'    => 'IGAZ (Kapcsoló be van kapcsolva)',
					'is_false'   => 'HAMIS (Kapcsoló nincs bekapcsolva)',
					'equals'     => 'EGYENLŐ a megadott értékkel',
					'not_equals' => 'NEM EGYENLŐ a megadott értékkel',
					'contains'   => 'TARTALMAZZA a megadott értéket',
				),
				'default'   => 'empty',
				'condition' => array(
					'szeducate_hide_if_empty_keys!' => '',
				),
			)
		);

		$element->add_control(
			'szeducate_hide_value',
			array(
				'label'       => 'Vizsgált érték',
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 3,
				'description' => 'Több érték is megadható, soronként egy - VAGY-kapcsolatban. Pl. külön sorban "bsc", "msc", "mikrokepzes": EGYENLŐ / TARTALMAZZA esetén elrejt, ha bármelyikkel egyezik ill. bármelyiket tartalmazza; NEM EGYENLŐ esetén, ha egyikkel sem egyezik.',
				'condition'   => array(
					'szeducate_hide_rule'           => array( 'equals', 'not_equals', 'contains' ),
					'szeducate_hide_if_empty_keys!' => '',
				),
			)
		);

		$element->add_control(
			'szeducate_hide_logic',
			array(
				'label'     => 'Több mező esetén a logika:',
				'type'      => \Elementor\Controls_Manager::SELECT,
				'options'   => array(
					'all_match' => 'Ha MINDEGYIK kiválasztott megfelel a feltételnek',
					'any_match' => 'Ha BÁRMELYIK kiválasztott megfelel a feltételnek',
				),
				'default'   => 'all_match',
				'condition' => array(
					'szeducate_hide_if_empty_keys!' => '',
				),
			)
		);

		$element->end_controls_section();
	}

	// A "SZEducate Láthatóság" szekció beállításai alapján el kell-e rejteni az elemet.
	// ($settings = az elem get_settings_for_display()-e, $data = a képzés adatai.)
	private function element_visibility_hidden( $settings, $data ) {
		if ( empty( $settings['szeducate_hide_if_empty_keys'] ) || ! is_array( $settings['szeducate_hide_if_empty_keys'] ) ) {
			return false;
		}
		$keys   = $settings['szeducate_hide_if_empty_keys'];
		$rule   = isset( $settings['szeducate_hide_rule'] ) ? $settings['szeducate_hide_rule'] : 'empty';
		$target = isset( $settings['szeducate_hide_value'] ) ? $settings['szeducate_hide_value'] : '';
		$logic  = isset( $settings['szeducate_hide_logic'] ) ? $settings['szeducate_hide_logic'] : 'all_match';

		$match_count = 0;
		$total_keys  = count( $keys );
		foreach ( $keys as $key ) {
			$actual = $this->get_rule_value( $key, $data );
			if ( $this->sz_rule_matches( $actual, $rule, $target ) ) {
				$match_count++;
			}
		}

		return ( $logic === 'all_match' )
			? ( $total_keys > 0 && $match_count === $total_keys )
			: ( $match_count > 0 );
	}

	// --- Atomic (V4) láthatóság -------------------------------------------------------

	// Az atomic prop-sémába felvett három beállítás. Egy elemhez egyetlen mező-feltétel
	// tartozik (nincs több-mezős ÉS/VAGY mint a V3 vezérlőnél) - az ÉS-kapcsolat beágyazott
	// konténerekkel, a VAGY a "Vizsgált érték" `|`-os felsorolásával megoldható.
	// Sima String prop, ami sanitize_text_field-en megy át: sortörést nem tárol, ezért
	// a több értéket nem soronként (mint a V3 textarea), hanem `|`-jellel választjuk el.
	public function add_atomic_visibility_props( $schema ) {
		$string_type = '\Elementor\Modules\AtomicWidgets\PropTypes\Primitives\String_Prop_Type';
		if ( ! is_array( $schema ) || ! class_exists( $string_type ) ) {
			return $schema;
		}

		foreach ( array( 'szeducate_hide_key', 'szeducate_hide_rule', 'szeducate_hide_value', 'szeducate_only_forms' ) as $prop ) {
			if ( isset( $schema[ $prop ] ) ) continue;
			$schema[ $prop ] = $string_type::make();
		}
		return $schema;
	}

	public function add_atomic_visibility_controls( $controls, $element ) {
		$section_class = '\Elementor\Modules\AtomicWidgets\Controls\Section';
		$select_class  = '\Elementor\Modules\AtomicWidgets\Controls\Types\Select_Control';
		$text_class    = '\Elementor\Modules\AtomicWidgets\Controls\Types\Text_Control';
		if ( ! is_array( $controls ) || ! class_exists( $section_class ) || ! class_exists( $select_class ) || ! class_exists( $text_class ) ) {
			return $controls;
		}

		$field_options = array();
		foreach ( $this->get_field_options() as $key => $label ) {
			$field_options[] = array( 'value' => $key, 'label' => $label );
		}

		$rule_options = array(
			array( 'value' => 'empty',      'label' => 'A mező ÜRES' ),
			array( 'value' => 'not_empty',  'label' => 'A mező NEM ÜRES' ),
			array( 'value' => 'is_true',    'label' => 'IGAZ (Kapcsoló be van kapcsolva)' ),
			array( 'value' => 'is_false',   'label' => 'HAMIS (Kapcsoló nincs bekapcsolva)' ),
			array( 'value' => 'equals',     'label' => 'EGYENLŐ a megadott értékkel' ),
			array( 'value' => 'not_equals', 'label' => 'NEM EGYENLŐ a megadott értékkel' ),
			array( 'value' => 'contains',   'label' => 'TARTALMAZZA a megadott értéket' ),
		);

		$controls[] = $section_class::make()
			->set_label( 'SZEducate Láthatóság' )
			->set_id( 'szeducate-visibility' )
			->set_items( array(
				// A mező-feltétellel ÉS-kapcsolatban: más képzési formánál az elem akkor is rejtett,
				// ha a vizsgált mező ki van töltve (pl. mikroképzésnél véletlenül kitöltött szakirányú adat).
				$text_class::bind_to( 'szeducate_only_forms' )
					->set_placeholder( 'pl. Mikroképzés | Előkészítő' )
					->set_label( 'Csak ezeknél a képzési formáknál látszik (| jellel)' ),
				$select_class::bind_to( 'szeducate_hide_key' )
					->set_options( $field_options )
					->set_placeholder( 'Nincs feltétel' )
					->set_label( 'Vizsgált mező' ),
				$select_class::bind_to( 'szeducate_hide_rule' )
					->set_options( $rule_options )
					->set_placeholder( 'A mező ÜRES' )
					->set_label( 'Elrejtés, ha...' ),
				$text_class::bind_to( 'szeducate_hide_value' )
					->set_placeholder( 'pl. Mikroképzés | Előkészítő' )
					->set_label( 'Vizsgált érték (több: | jellel)' ),
			) );

		return $controls;
	}

	// Az elem láthatóság-beállításai a V3 vezérlők kulcsaival ($settings alak), hogy a
	// szabály-kiértékelés (element_visibility_hidden / sz_rule_matches) közös maradjon.
	private function get_visibility_settings( $element ) {
		if ( ! method_exists( $element, 'get_atomic_setting' ) ) {
			return $element->get_settings_for_display();
		}

		$key = $element->get_atomic_setting( 'szeducate_hide_key' );
		if ( ! is_string( $key ) || $key === '' ) {
			return array();
		}
		$rule  = $element->get_atomic_setting( 'szeducate_hide_rule' );
		$value = $element->get_atomic_setting( 'szeducate_hide_value' );

		return array(
			'szeducate_hide_if_empty_keys' => array( $key ),
			'szeducate_hide_rule'          => ( is_string( $rule ) && $rule !== '' ) ? $rule : 'empty',
			// A V3 szabály-logika soronként várja a több értéket.
			'szeducate_hide_value'         => str_replace( '|', "\n", is_string( $value ) ? $value : '' ),
			'szeducate_hide_logic'         => 'all_match',
		);
	}

	// Az atomic elem "csak ezeknél a képzési formáknál látszik" listája (üres = nincs megkötés).
	private function get_only_forms( $element ) {
		if ( ! method_exists( $element, 'get_atomic_setting' ) ) {
			return array();
		}
		$raw = $element->get_atomic_setting( 'szeducate_only_forms' );
		if ( ! is_string( $raw ) || trim( $raw ) === '' ) {
			return array();
		}
		return array_values( array_filter( array_map( 'trim', explode( '|', $raw ) ), function ( $f ) { return $f !== ''; } ) );
	}

	public function should_render_element( $should_render, $element ) {
		if ( ! $should_render ) return $should_render;

		$settings   = $this->get_visibility_settings( $element );
		$only_forms = $this->get_only_forms( $element );
		$has_keys   = ! empty( $settings['szeducate_hide_if_empty_keys'] ) && is_array( $settings['szeducate_hide_if_empty_keys'] );

		if ( ! $has_keys && empty( $only_forms ) ) {
			return $should_render;
		}

		if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			return $should_render;
		}

		$post_id = get_the_ID();
		if ( ! $post_id || get_post_type( $post_id ) !== 'sz_course' ) return false;

		require_once SZEDUCATE_PLUGIN_DIR . 'includes/class-szeducate-client.php';
		$data = SZEducate_Client::get_course_data_for_post( $post_id );
		if ( ! is_array( $data ) ) return false;

		if ( ! empty( $only_forms ) ) {
			$form = isset( $data['kepzesi_forma'] ) ? trim( (string) $data['kepzesi_forma'] ) : '';
			if ( ! in_array( $form, $only_forms, true ) ) return false;
		}

		if ( ! $has_keys ) return $should_render;

		return $this->element_visibility_hidden( $settings, $data ) ? false : $should_render;
	}

	// --- Harmonika (accordion) füleinek feltételes elrejtése -------------------------

	// Csak a KLASSZIKUS 'accordion' widgethez szúrjuk be a "Feltételes fülek" szekciót.
	// A 'nested-accordion' a saját "items" repeaterét és a gyerek-konténereit szigorúan
	// szinkronban tartja - egy külső vezérlő-szekció beszúrása a szerkesztőben megbontja
	// (fantom konténerek). Ott a fül tartalmi KONTÉNERÉRE tett SZEducate Láthatóság a
	// megoldás (lásd filter_accordion_conditional_tabs get_children() ága).
	public function maybe_add_accordion_item_visibility( $element, $section_id, $args ) {
		if ( ! is_object( $element ) || ! method_exists( $element, 'get_name' ) ) return;
		if ( $element->get_name() !== 'accordion' ) return;

		static $added = array();
		$oid = spl_object_id( $element );
		if ( isset( $added[ $oid ] ) ) return;

		// A klasszikus Accordion elemei a 'section_tabs' szakaszban vannak - utána szúrjuk be.
		if ( $section_id === 'section_tabs' ) {
			$added[ $oid ] = true;
			$this->add_accordion_item_visibility_section( $element );
		}
	}

	private function add_accordion_item_visibility_section( $element ) {
		$options = $this->get_field_options();

		$element->start_controls_section(
			'szeducate_accordion_visibility',
			array(
				'label' => 'SZEducate: Feltételes fülek',
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$element->add_control(
			'szeducate_accordion_note',
			array(
				'type'            => \Elementor\Controls_Manager::RAW_HTML,
				'raw'             => 'Csak Képzés (sz_course) oldalon hat. A "Fül sorszáma" a fenti "Harmonika elemek" lista pozíciója (1 = első). Ha a feltétel teljesül, a fül fejléce ÉS tartalma is eltűnik.',
				'content_classes' => 'elementor-descriptor',
			)
		);

		$repeater = new \Elementor\Repeater();
		$repeater->add_control(
			'tab_number',
			array( 'label' => 'Fül sorszáma', 'type' => \Elementor\Controls_Manager::NUMBER, 'min' => 1, 'step' => 1, 'default' => 1 )
		);
		$repeater->add_control(
			'field_key',
			array( 'label' => 'Vizsgált mező', 'type' => \Elementor\Controls_Manager::SELECT2, 'options' => $options, 'label_block' => true )
		);
		$repeater->add_control(
			'rule',
			array(
				'label'   => 'Elrejtés, ha a mező...',
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'empty',
				'options' => array(
					'empty'      => 'ÜRES',
					'not_empty'  => 'NEM ÜRES',
					'is_true'    => 'IGAZ (Kapcsoló be)',
					'is_false'   => 'HAMIS (Kapcsoló ki)',
					'equals'     => 'EGYENLŐ ezzel',
					'not_equals' => 'NEM EGYENLŐ ezzel',
					'contains'   => 'TARTALMAZZA ezt',
				),
			)
		);
		$repeater->add_control(
			'value',
			array(
				'label'       => 'Érték',
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 3,
				'description' => 'Több érték: soronként egy, VAGY-kapcsolatban.',
				'condition'   => array( 'rule' => array( 'equals', 'not_equals', 'contains' ) ),
			)
		);

		$element->add_control(
			'szeducate_conditional_tabs',
			array(
				'label'       => 'Feltételek',
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(),
				'title_field' => 'Fül #{{{ tab_number }}}',
			)
		);

		$element->end_controls_section();
	}

	public function filter_accordion_conditional_tabs( $content, $widget ) {
		if ( ! is_object( $widget ) || ! method_exists( $widget, 'get_name' ) ) {
			return $content;
		}
		$name = $widget->get_name();
		if ( $name !== 'accordion' && $name !== 'nested-accordion' ) {
			return $content;
		}
		if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			return $content;
		}
		if ( strpos( $content, 'accordion' ) === false ) {
			return $content;
		}

		$post_id = get_the_ID();
		if ( ! $post_id || get_post_type( $post_id ) !== 'sz_course' ) {
			return $content;
		}

		$settings = $widget->get_settings_for_display();
		$rules    = isset( $settings['szeducate_conditional_tabs'] ) && is_array( $settings['szeducate_conditional_tabs'] )
			? $settings['szeducate_conditional_tabs'] : array();

		$children = ( $name === 'nested-accordion' && method_exists( $widget, 'get_children' ) )
			? $widget->get_children() : array();

		if ( empty( $rules ) && empty( $children ) ) {
			return $content;
		}

		require_once SZEDUCATE_PLUGIN_DIR . 'includes/class-szeducate-client.php';
		$data = SZEducate_Client::get_course_data_for_post( $post_id );
		if ( ! is_array( $data ) ) {
			return $content;
		}

		$hide = array();

		// 1. A widgetre felvett "SZEducate: Feltételes fülek" szabályok (sorszám alapján).
		foreach ( $rules as $r ) {
			$n   = isset( $r['tab_number'] ) ? intval( $r['tab_number'] ) : 0;
			$key = isset( $r['field_key'] ) ? trim( (string) $r['field_key'] ) : '';
			if ( $n < 1 || $key === '' ) continue;
			$actual = $this->get_rule_value( $key, $data );
			$rule   = isset( $r['rule'] ) ? $r['rule'] : 'empty';
			$value  = isset( $r['value'] ) ? $r['value'] : '';
			if ( $this->sz_rule_matches( $actual, $rule, $value ) ) {
				$hide[ $n ] = true;
			}
		}

		// 2. Nested harmonika: a fül tartalmi konténerére felvett SZEducate Láthatóság is
		//    számít - a konténer tartalma amúgy is elrejtődik (should_render_element),
		//    itt a hozzá tartozó fül-fejlécet is kivesszük, hogy ne maradjon árva cím.
		if ( is_array( $children ) ) {
			$ci = 0;
			foreach ( $children as $child ) {
				$ci++;
				if ( ! is_object( $child ) || ! method_exists( $child, 'get_settings_for_display' ) ) continue;
				if ( $this->element_visibility_hidden( $child->get_settings_for_display(), $data ) ) {
					$hide[ $ci ] = true;
				}
			}
		}

		if ( empty( $hide ) ) {
			return $content;
		}

		return $this->remove_accordion_items( $content, array_keys( $hide ) );
	}

	// A megadott (1-alapú) sorszámú harmonika-fül elemeket kiveszi a HTML-ből
	// (klasszikus: .elementor-accordion-item ; nested: .e-n-accordion-item = <details>).
	// Ha a szerkezet nem az elvárt, vagy a DOM-feldolgozás hibázik, az eredetit adja vissza.
	private function remove_accordion_items( $html, $indexes ) {
		if ( ! class_exists( 'DOMDocument' ) || trim( $html ) === '' ) {
			return $html;
		}

		$prev_errors = libxml_use_internal_errors( true );
		$dom = new DOMDocument();
		$loaded = $dom->loadHTML(
			'<html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>',
			LIBXML_HTML_NODEFDTD
		);
		libxml_clear_errors();
		libxml_use_internal_errors( $prev_errors );

		if ( ! $loaded ) {
			return $html;
		}

		$body = $dom->getElementsByTagName( 'body' )->item( 0 );
		if ( ! $body ) {
			return $html;
		}

		$has_class = function( $cls ) {
			return 'contains(concat(" ", normalize-space(@class), " "), " ' . $cls . ' ")';
		};

		$xpath = new DOMXPath( $dom );
		$items = null;
		foreach ( array( 'elementor-accordion', 'e-n-accordion' ) as $wrap ) {
			$item = ( $wrap === 'e-n-accordion' ) ? 'e-n-accordion-item' : 'elementor-accordion-item';
			$q = $xpath->query( '//*[' . $has_class( $wrap ) . ']/*[' . $has_class( $item ) . ']' );
			if ( $q && $q->length > 0 ) { $items = $q; break; }
		}
		if ( ! $items || $items->length === 0 ) {
			// Tartalék: bármely *-accordion-item, dokumentum-sorrendben.
			$items = $xpath->query( '//*[' . $has_class( 'elementor-accordion-item' ) . ' or ' . $has_class( 'e-n-accordion-item' ) . ']' );
		}
		if ( ! $items || $items->length === 0 ) {
			return $html;
		}

		$nodes   = iterator_to_array( $items );
		$removed = false;
		foreach ( $indexes as $i ) {
			$idx = intval( $i ) - 1;
			if ( $idx >= 0 && isset( $nodes[ $idx ] ) && $nodes[ $idx ]->parentNode ) {
				$nodes[ $idx ]->parentNode->removeChild( $nodes[ $idx ] );
				$removed = true;
			}
		}
		if ( ! $removed ) {
			return $html;
		}

		$out = '';
		foreach ( $body->childNodes as $child ) {
			$out .= $dom->saveHTML( $child );
		}
		return $out !== '' ? $out : $html;
	}
}
