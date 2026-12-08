<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Egy "repeater" (ismétlődő sorokból álló, pl. Tantárgyak/Díjtételek/Ösztöndíjak)
// típusú séma-mező megjelenítésére. A Dynamic Tag-gel szemben (ami csak sima
// szöveges mezőkhöz való, és tömb-a-tömbben adatokat nem tud értelmesen kiírni)
// ez a Widget ismeri a repeater al-mezőit (sub_fields), és azokból épít
// táblázatot vagy kártyás elrendezést, teljes Stílus-vezérlőkkel.
require_once SZEDUCATE_PLUGIN_DIR . 'includes/class-szeducate-video-embed.php';

class SZEducate_Repeater_Widget extends \Elementor\Widget_Base {

	public function get_name() { return 'szeducate_repeater'; }
	public function get_title() { return 'SZEducate Ismétlődő Lista (Repeater)'; }
	public function get_icon() { return 'eicon-table'; }
	public function get_categories() { return [ 'general' ]; }

	// Egy repeater-oszlop (al-mező) egyedi CSS osztálya - a repeater-mező kulcsát is
	// belefűzzük, hogy két különböző repeater azonos kulcsú oszlopa se keveredjen.
	private function col_class( $repeater_key, $sub_key ) {
		$rk = sanitize_html_class( $repeater_key );
		$sk = sanitize_html_class( $sub_key );
		if ( $rk === '' ) $rk = 'r' . substr( md5( (string) $repeater_key ), 0, 8 );
		if ( $sk === '' ) $sk = 'c' . substr( md5( (string) $sub_key ), 0, 8 );
		return 'sz-repeater-col-' . $rk . '__' . $sk;
	}

	private function get_repeater_fields() {
		$schema_json = get_option( 'szeducate_local_schema', '[]' );
		$schema = json_decode( $schema_json, true );
		$fields = array();

		if ( is_array( $schema ) ) {
			foreach ( $schema as $group ) {
				if ( empty( $group['fields'] ) || ! is_array( $group['fields'] ) ) continue;
				foreach ( $group['fields'] as $field ) {
					if ( isset( $field['type'] ) && $field['type'] === 'repeater' && isset( $field['key'] ) ) {
						$fields[ $field['key'] ] = $field;
					}
				}
			}
		}

		return $fields;
	}

	protected function register_controls() {

		$repeater_fields = $this->get_repeater_fields();
		$options = array( '' => '-- Válassz Repeater mezőt --' );
		foreach ( $repeater_fields as $key => $field ) {
			$label = isset( $field['label'] ) ? $field['label'] : $key;
			$options[ $key ] = $label . ' [' . $key . ']';
		}

		$this->start_controls_section(
			'content_section',
			[
				'label' => 'Adat Forrás',
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			]
		);

		$this->add_control(
			'repeater_field_key',
			[
				'label'       => 'Megjelenítendő Mező',
				'type'        => \Elementor\Controls_Manager::SELECT,
				'options'     => $options,
				'default'     => '',
				'description' => 'Csak a Séma Tervezőben "Ismétlődő Lista" (repeater) típusúra állított mezők jelennek meg itt.',
			]
		);

		$this->add_control(
			'layout',
			[
				'label'   => 'Elrendezés',
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => [
					'table'      => 'Táblázat',
					// A régi "cards": minden almező címke + érték sorpárként. Az új,
					// szerepekhez rendelt elrendezés külön érték, hogy a meglévő oldalak ne változzanak.
					'cards'      => 'Kártyák (címke + érték)',
					'role_cards' => 'Kártyák (szerepekkel)',
				],
				'default' => 'table',
			]
		);

		// --- "Kártyák (szerepekkel)": az almezők szerepekhez rendelése ---
		// A kiválasztott repeater-mező almezőiből választhat a szerkesztő; minden repeaterhez
		// külön vezérlő-készlet készül, feltételhez kötve (mint az oszloponkénti igazításnál),
		// így mindig csak az aktuális mező almezői kínálkoznak.
		$this->add_control(
			'role_cards_heading',
			[
				'label'     => 'Almezők szerepei',
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => [ 'layout' => 'role_cards' ],
			]
		);

		$has_role_subs = false;
		foreach ( $repeater_fields as $rk => $rfield ) {
			$subs = ! empty( $rfield['sub_fields'] ) ? $rfield['sub_fields'] : array();
			$opts = array( '' => '— nincs —' );
			foreach ( $subs as $sf ) {
				if ( empty( $sf['key'] ) ) continue;
				$opts[ $sf['key'] ] = ( ! empty( $sf['label'] ) ? $sf['label'] : $sf['key'] ) . ' [' . $sf['key'] . ']';
			}
			if ( count( $opts ) === 1 ) continue;
			$has_role_subs = true;

			foreach ( $this->card_roles() as $role => $role_label ) {
				$this->add_control(
					$this->role_control_id( $role, $rk ),
					[
						'label'       => $role_label,
						'type'        => \Elementor\Controls_Manager::SELECT,
						'options'     => $opts,
						'default'     => '',
						'label_block' => true,
						'condition'   => [ 'layout' => 'role_cards', 'repeater_field_key' => $rk ],
					]
				);
			}
		}

		if ( ! $has_role_subs ) {
			$this->add_control(
				'role_cards_empty_note',
				[
					'type'      => \Elementor\Controls_Manager::RAW_HTML,
					'raw'       => 'A sémában nincs al-mezőkkel rendelkező Repeater mező.',
					'condition' => [ 'layout' => 'role_cards' ],
				]
			);
		}

		$this->add_control(
			'role_button_fixed',
			[
				'label'       => 'Fix gomb felirat',
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => 'pl. Tovább',
				'description' => 'Ha a „Gomb felirat” szerephez nincs almező, vagy a sorban üres, ez a felirat jelenik meg. Gomb csak akkor lesz, ha a sorban van Link URL.',
				'condition'   => [ 'layout' => 'role_cards' ],
			]
		);

		$this->add_control(
			'role_title_tag',
			[
				'label'     => 'Cím HTML-címkéje',
				'type'      => \Elementor\Controls_Manager::SELECT,
				'options'   => [ 'h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4', 'h5' => 'H5', 'h6' => 'H6', 'div' => 'div', 'p' => 'p' ],
				'default'   => 'h3',
				'condition' => [ 'layout' => 'role_cards' ],
			]
		);

		$this->add_control(
			'role_mode',
			[
				'label'     => 'Megjelenítés',
				'type'      => \Elementor\Controls_Manager::SELECT,
				'options'   => [
					'grid'     => 'Rács',
					'carousel' => 'Lapozós carousel',
				],
				'default'   => 'grid',
				'condition' => [ 'layout' => 'role_cards' ],
			]
		);

		$this->add_control(
			'role_autoplay',
			[
				'label'        => 'Automatikus léptetés',
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => 'Igen',
				'label_off'    => 'Nem',
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => 'Egérrel fölé állva megáll; a „csökkentett mozgás” böngészőbeállításnál soha nem mozog. A szerkesztőben nem léptet.',
				'condition'    => [ 'layout' => 'role_cards', 'role_mode' => 'carousel' ],
			]
		);

		$this->add_control(
			'role_first_delay',
			[
				'label'     => 'Első lépés előtt (mp)',
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'default'   => 3,
				'min'       => 0.5,
				'max'       => 30,
				'step'      => 0.5,
				'condition' => [ 'layout' => 'role_cards', 'role_mode' => 'carousel', 'role_autoplay' => 'yes' ],
			]
		);

		$this->add_control(
			'role_interval',
			[
				'label'     => 'Lépések között (mp)',
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'default'   => 2,
				'min'       => 0.5,
				'max'       => 30,
				'step'      => 0.5,
				'condition' => [ 'layout' => 'role_cards', 'role_mode' => 'carousel', 'role_autoplay' => 'yes' ],
			]
		);

		$this->add_control(
			'role_arrows',
			[
				'label'        => 'Előző / Következő gomb',
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => 'Igen',
				'label_off'    => 'Nem',
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => [ 'layout' => 'role_cards', 'role_mode' => 'carousel' ],
			]
		);

		$this->add_control(
			'show_header',
			[
				'label'        => 'Fejléc sor megjelenítése',
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => 'Igen',
				'label_off'    => 'Nem',
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => [ 'layout' => 'table' ],
			]
		);

		$this->add_control(
			'striped_rows',
			[
				'label'        => 'Csíkozott sorok',
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => 'Igen',
				'label_off'    => 'Nem',
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => [ 'layout' => 'table' ],
			]
		);

		$this->add_control(
			'merge_matching_cells',
			[
				'label'        => 'Azonos cellák függőleges egyesítése',
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => 'Igen',
				'label_off'    => 'Nem',
				'return_value' => 'yes',
				'default'      => '',
				'description'  => 'Oszloponként külön vizsgálva: az egymás alatt közvetlenül ismétlődő, azonos értékű cellákat egyetlen cellává vonja össze (rowspan). Üres cellákat nem egyesít.',
				'condition'    => [ 'layout' => 'table' ],
			]
		);

		$this->add_control(
			'empty_text',
			[
				'label'     => 'Szöveg, ha nincs adat',
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => '',
				'separator' => 'before',
			]
		);

		$this->end_controls_section();

		// --- Táblázat elrendezés stílusa ---
		$this->start_controls_section(
			'style_table_section',
			[
				'label'     => 'Táblázat Stílusa',
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => [ 'layout' => 'table' ],
			]
		);

		$this->add_control(
			'header_bg_color',
			[
				'label'     => 'Fejléc Háttérszín',
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#242943',
				'selectors' => [ '{{WRAPPER}} .sz-repeater-th' => 'background-color: {{VALUE}};' ],
			]
		);

		$this->add_control(
			'header_text_color',
			[
				'label'     => 'Fejléc Szövegszín',
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#FFFFFF',
				'selectors' => [ '{{WRAPPER}} .sz-repeater-th' => 'color: {{VALUE}};' ],
			]
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			[
				'name'     => 'header_typography',
				'label'    => 'Fejléc Tipográfia',
				'selector' => '{{WRAPPER}} .sz-repeater-th',
				'fields_options' => [
					'font_weight'    => [ 'default' => '700' ],
					'text_transform' => [ 'default' => 'uppercase' ],
					'font_size'      => [ 'default' => [ 'unit' => 'px', 'size' => 12 ] ],
				],
			]
		);

		$this->add_control(
			'row_bg_color',
			[
				'label'     => 'Sor Háttérszín',
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#FFFFFF',
				'selectors' => [ '{{WRAPPER}} .sz-repeater-tr' => 'background-color: {{VALUE}};' ],
			]
		);

		$this->add_control(
			'row_stripe_bg_color',
			[
				'label'     => 'Páratlan Sor Háttérszín',
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#F8F9FA',
				'selectors' => [ '{{WRAPPER}} .sz-repeater-tr-odd' => 'background-color: {{VALUE}};' ],
				'condition' => [ 'striped_rows' => 'yes' ],
			]
		);

		$this->add_control(
			'cell_text_color',
			[
				'label'     => 'Cella Szövegszín',
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#242943',
				'selectors' => [ '{{WRAPPER}} .sz-repeater-td' => 'color: {{VALUE}};' ],
			]
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			[
				'name'     => 'cell_typography',
				'label'    => 'Cella Tipográfia',
				'selector' => '{{WRAPPER}} .sz-repeater-td',
			]
		);

		$this->add_responsive_control(
			'cell_padding',
			[
				'label'      => 'Cella Belső Margó (Padding)',
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'default'    => [ 'top' => 12, 'right' => 16, 'bottom' => 12, 'left' => 16, 'unit' => 'px' ],
				'selectors'  => [
					'{{WRAPPER}} .sz-repeater-th, {{WRAPPER}} .sz-repeater-td' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			[
				'name'     => 'cell_border',
				'label'    => 'Cella Elválasztó',
				'selector' => '{{WRAPPER}} .sz-repeater-th, {{WRAPPER}} .sz-repeater-td',
				'fields_options' => [
					'border' => [ 'default' => 'solid' ],
					'width'  => [ 'default' => [ 'top' => '0', 'right' => '0', 'bottom' => '1', 'left' => '0', 'unit' => 'px', 'isLinked' => false ] ],
					'color'  => [ 'default' => '#E5E7EB' ],
				],
			]
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			[
				'name'     => 'table_border',
				'label'    => 'Táblázat Kerete',
				'selector' => '{{WRAPPER}} .sz-repeater-table-el',
			]
		);

		$this->add_responsive_control(
			'table_border_radius',
			[
				'label'      => 'Táblázat Lekerekítése',
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'default'    => [ 'top' => 8, 'right' => 8, 'bottom' => 8, 'left' => 8, 'unit' => 'px' ],
				'selectors'  => [
					'{{WRAPPER}} .sz-repeater-table-wrap' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}; overflow: hidden;',
				],
			]
		);

		$this->end_controls_section();

		// --- Oszloponkénti igazítás (táblázat nézet) ---
		// A séma minden repeater-mezőjének minden al-mezőjéhez legenerálunk egy
		// vízszintes + függőleges igazítás vezérlőt, feltételhez kötve, hogy csak a
		// kiválasztott mezőé jelenjen meg. Az összevont (rowspan) cellák igazítását
		// a render() inline "!important"-tal középre kényszeríti, ezt itt nem lehet
		// felülírni - szándékosan.
		$this->start_controls_section(
			'style_col_align_section',
			[
				'label'     => 'Oszloponkénti igazítás',
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => [ 'layout' => 'table' ],
			]
		);

		$halign_options = [
			'left'   => [ 'title' => 'Balra',   'icon' => 'eicon-text-align-left' ],
			'center' => [ 'title' => 'Középre', 'icon' => 'eicon-text-align-center' ],
			'right'  => [ 'title' => 'Jobbra',  'icon' => 'eicon-text-align-right' ],
		];
		$valign_options = [
			'top'    => [ 'title' => 'Felülre', 'icon' => 'eicon-v-align-top' ],
			'middle' => [ 'title' => 'Középre', 'icon' => 'eicon-v-align-middle' ],
			'bottom' => [ 'title' => 'Alulra',  'icon' => 'eicon-v-align-bottom' ],
		];

		$has_any_align = false;
		foreach ( $repeater_fields as $rk => $rfield ) {
			$subs = ! empty( $rfield['sub_fields'] ) ? $rfield['sub_fields'] : array();
			foreach ( $subs as $sf ) {
				if ( empty( $sf['key'] ) ) continue;
				$has_any_align = true;
				$sk  = $sf['key'];
				$lbl = ! empty( $sf['label'] ) ? $sf['label'] : $sk;
				$cid = preg_replace( '/[^a-z0-9_]/i', '_', $rk . '__' . $sk );
				$sel = '{{WRAPPER}} .' . $this->col_class( $rk, $sk );

				$this->add_control(
					"colalign_head_{$cid}",
					[
						'label'     => $lbl,
						'type'      => \Elementor\Controls_Manager::HEADING,
						'separator' => 'before',
						'condition' => [ 'repeater_field_key' => $rk ],
					]
				);
				$this->add_responsive_control(
					"colalign_h_{$cid}",
					[
						'label'     => 'Vízszintes',
						'type'      => \Elementor\Controls_Manager::CHOOSE,
						'options'   => $halign_options,
						'condition' => [ 'repeater_field_key' => $rk ],
						'selectors' => [ $sel => 'text-align: {{VALUE}};' ],
					]
				);
				$this->add_responsive_control(
					"colalign_v_{$cid}",
					[
						'label'     => 'Függőleges',
						'type'      => \Elementor\Controls_Manager::CHOOSE,
						'options'   => $valign_options,
						'condition' => [ 'repeater_field_key' => $rk ],
						'selectors' => [ $sel => 'vertical-align: {{VALUE}};' ],
					]
				);
			}
		}

		if ( ! $has_any_align ) {
			$this->add_control(
				'colalign_empty_note',
				[
					'type' => \Elementor\Controls_Manager::RAW_HTML,
					'raw'  => 'A sémában nincs al-mezőkkel rendelkező Repeater mező.',
				]
			);
		}

		$this->end_controls_section();

		// --- Kártyás elrendezés stílusa ---
		$this->start_controls_section(
			'style_cards_section',
			[
				'label'     => 'Kártyák Stílusa',
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => [ 'layout' => 'cards' ],
			]
		);

		$this->add_responsive_control(
			'cards_columns',
			[
				'label'          => 'Oszlopok száma',
				'type'           => \Elementor\Controls_Manager::SELECT,
				'default'        => '2',
				'tablet_default' => '1',
				'mobile_default' => '1',
				'options'        => [
					'1' => '1 Oszlop',
					'2' => '2 Oszlop',
					'3' => '3 Oszlop',
					'4' => '4 Oszlop',
				],
				'selectors'      => [
					'{{WRAPPER}} .sz-repeater-cards' => 'grid-template-columns: repeat({{VALUE}}, 1fr);',
				],
			]
		);

		$this->add_responsive_control(
			'cards_gap',
			[
				'label'      => 'Kártyák közötti térköz',
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => [ 'px', 'em' ],
				'default'    => [ 'unit' => 'px', 'size' => 16 ],
				'selectors'  => [
					'{{WRAPPER}} .sz-repeater-cards' => 'gap: {{SIZE}}{{UNIT}};',
				],
			]
		);

		$this->add_control(
			'card_bg_color',
			[
				'label'     => 'Kártya Háttérszín',
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#FFFFFF',
				'selectors' => [ '{{WRAPPER}} .sz-repeater-card' => 'background-color: {{VALUE}};' ],
			]
		);

		$this->add_responsive_control(
			'card_padding',
			[
				'label'      => 'Kártya Belső Margó (Padding)',
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'default'    => [ 'top' => 20, 'right' => 20, 'bottom' => 20, 'left' => 20, 'unit' => 'px' ],
				'selectors'  => [ '{{WRAPPER}} .sz-repeater-card' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ],
			]
		);

		$this->add_responsive_control(
			'card_border_radius',
			[
				'label'      => 'Kártya Lekerekítése',
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%', 'em' ],
				'default'    => [ 'top' => 12, 'right' => 12, 'bottom' => 12, 'left' => 12, 'unit' => 'px' ],
				'selectors'  => [ '{{WRAPPER}} .sz-repeater-card' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ],
			]
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			[
				'name'     => 'card_border',
				'selector' => '{{WRAPPER}} .sz-repeater-card',
			]
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			[
				'name'     => 'card_box_shadow',
				'selector' => '{{WRAPPER}} .sz-repeater-card',
			]
		);

		$this->add_control(
			'card_row_heading',
			[
				'label'     => 'Kártyán belüli sorok',
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			]
		);

		$this->add_control(
			'card_label_color',
			[
				'label'     => 'Címke Szövegszín',
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#8C8F94',
				'selectors' => [ '{{WRAPPER}} .sz-repeater-card-label' => 'color: {{VALUE}};' ],
			]
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			[
				'name'     => 'card_label_typography',
				'label'    => 'Címke Tipográfia',
				'selector' => '{{WRAPPER}} .sz-repeater-card-label',
				'fields_options' => [
					'font_size'      => [ 'default' => [ 'unit' => 'px', 'size' => 12 ] ],
					'text_transform' => [ 'default' => 'uppercase' ],
				],
			]
		);

		$this->add_control(
			'card_value_color',
			[
				'label'     => 'Érték Szövegszín',
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#242943',
				'selectors' => [ '{{WRAPPER}} .sz-repeater-card-value' => 'color: {{VALUE}};' ],
			]
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			[
				'name'     => 'card_value_typography',
				'label'    => 'Érték Tipográfia',
				'selector' => '{{WRAPPER}} .sz-repeater-card-value',
			]
		);

		$this->add_responsive_control(
			'card_row_spacing',
			[
				'label'      => 'Sorok közötti térköz',
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => [ 'px', 'em' ],
				'default'    => [ 'unit' => 'px', 'size' => 8 ],
				'selectors'  => [
					'{{WRAPPER}} .sz-repeater-card-row' => 'margin-bottom: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .sz-repeater-card-row:last-child' => 'margin-bottom: 0;',
				],
			]
		);

		$this->end_controls_section();

		$this->register_role_cards_style_controls();
	}

	// --- "Kártyák (szerepekkel)" stílus-vezérlők ---
	// Szándékosan kevés: az oszlopszám, térköz és néhány alapszín / tipográfia. A finomabb
	// formázást a téma / sablon végezheti a stabil .szeducate-card* osztályokkal.
	private function register_role_cards_style_controls() {
		$this->start_controls_section(
			'style_role_cards_section',
			[
				'label'     => 'Kártyák (szerepekkel) Stílusa',
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => [ 'layout' => 'role_cards' ],
			]
		);

		$this->add_responsive_control(
			'rcards_columns',
			[
				'label'          => 'Oszlopok száma',
				'type'           => \Elementor\Controls_Manager::SELECT,
				'default'        => '3',
				'tablet_default' => '2',
				'mobile_default' => '1',
				'options'        => [ '1' => '1', '2' => '2', '3' => '3', '4' => '4', '5' => '5', '6' => '6' ],
				'selectors'      => [ '{{WRAPPER}} .szeducate-cards' => '--szeducate-cards-cols: {{VALUE}};' ],
			]
		);

		$this->add_responsive_control(
			'rcards_gap',
			[
				'label'      => 'Kártyák közötti térköz',
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => [ 'px', 'em' ],
				'range'      => [ 'px' => [ 'min' => 0, 'max' => 80 ] ],
				'default'    => [ 'unit' => 'px', 'size' => 20 ],
				'selectors'  => [ '{{WRAPPER}} .szeducate-cards' => '--szeducate-cards-gap: {{SIZE}}{{UNIT}};' ],
			]
		);

		$this->add_control(
			'rcard_bg_color',
			[
				'label'     => 'Kártya Háttérszín',
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => [ '{{WRAPPER}} .szeducate-card' => 'background-color: {{VALUE}};' ],
			]
		);

		$this->add_responsive_control(
			'rcard_body_padding',
			[
				'label'      => 'Kártya szöveges részének belső margója',
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', '%' ],
				'default'    => [ 'top' => 16, 'right' => 16, 'bottom' => 16, 'left' => 16, 'unit' => 'px' ],
				'selectors'  => [ '{{WRAPPER}} .szeducate-card__body' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ],
			]
		);

		$this->add_responsive_control(
			'rcard_radius',
			[
				'label'      => 'Kártya Lekerekítése',
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%', 'em' ],
				'selectors'  => [ '{{WRAPPER}} .szeducate-card' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ],
			]
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			[
				'name'     => 'rcard_border',
				'selector' => '{{WRAPPER}} .szeducate-card',
			]
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			[
				'name'     => 'rcard_box_shadow',
				'selector' => '{{WRAPPER}} .szeducate-card',
			]
		);

		$this->add_control(
			'rcard_img_ratio',
			[
				'label'     => 'Kép képaránya',
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => '16 / 10',
				'separator' => 'before',
				'options'   => [
					'auto'   => 'Eredeti (nem vág)',
					'16 / 9' => '16:9',
					'16 / 10' => '16:10',
					'4 / 3'  => '4:3',
					'1 / 1'  => '1:1 (négyzet)',
					'3 / 4'  => '3:4 (álló)',
				],
				'selectors' => [ '{{WRAPPER}} .szeducate-card__media' => 'aspect-ratio: {{VALUE}};' ],
			]
		);

		$this->add_control(
			'rcard_img_fit',
			[
				'label'     => 'Kép illesztése',
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'cover',
				'options'   => [ 'cover' => 'Kitölti (vág)', 'contain' => 'Belefér (nem vág)' ],
				'selectors' => [ '{{WRAPPER}} .szeducate-card__img' => 'object-fit: {{VALUE}};' ],
			]
		);

		$this->add_control(
			'rcard_title_heading',
			[
				'label'     => 'Cím',
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			]
		);
		$this->add_control(
			'rcard_title_color',
			[
				'label'     => 'Cím Szövegszín',
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => [ '{{WRAPPER}} .szeducate-card__title, {{WRAPPER}} .szeducate-card__title a' => 'color: {{VALUE}};' ],
			]
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			[
				'name'     => 'rcard_title_typography',
				'label'    => 'Cím Tipográfia',
				'selector' => '{{WRAPPER}} .szeducate-card__title',
			]
		);

		$this->add_control(
			'rcard_subtitle_heading',
			[
				'label'     => 'Alcím',
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			]
		);
		$this->add_control(
			'rcard_subtitle_color',
			[
				'label'     => 'Alcím Szövegszín',
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => [ '{{WRAPPER}} .szeducate-card__subtitle' => 'color: {{VALUE}};' ],
			]
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			[
				'name'     => 'rcard_subtitle_typography',
				'label'    => 'Alcím Tipográfia',
				'selector' => '{{WRAPPER}} .szeducate-card__subtitle',
			]
		);

		$this->add_control(
			'rcard_text_heading',
			[
				'label'     => 'Szöveg',
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			]
		);
		$this->add_control(
			'rcard_text_color',
			[
				'label'     => 'Szöveg Szövegszín',
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => [ '{{WRAPPER}} .szeducate-card__text' => 'color: {{VALUE}};' ],
			]
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			[
				'name'     => 'rcard_text_typography',
				'label'    => 'Szöveg Tipográfia',
				'selector' => '{{WRAPPER}} .szeducate-card__text',
			]
		);

		$this->add_control(
			'rcard_btn_heading',
			[
				'label'     => 'Gomb',
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			]
		);
		$this->add_control(
			'rcard_btn_bg',
			[
				'label'     => 'Gomb Háttérszín',
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => [ '{{WRAPPER}} .szeducate-card__btn' => 'background-color: {{VALUE}};' ],
			]
		);
		$this->add_control(
			'rcard_btn_color',
			[
				'label'     => 'Gomb Szövegszín',
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => [ '{{WRAPPER}} .szeducate-card__btn' => 'color: {{VALUE}};' ],
			]
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			[
				'name'     => 'rcard_btn_typography',
				'label'    => 'Gomb Tipográfia',
				'selector' => '{{WRAPPER}} .szeducate-card__btn',
			]
		);

		$this->end_controls_section();
	}

	private function card_roles() {
		return array(
			'image'    => 'Kép',
			'title'    => 'Cím',
			'subtitle' => 'Alcím',
			'text'     => 'Szöveg',
			'link'     => 'Link URL',
			'button'   => 'Gomb felirat',
			'video'    => 'Videó URL',
		);
	}

	// Egy szerep vezérlő-azonosítója repeaterenként. A kulcsot hash-eljük, mert a
	// repeater-kulcsok kötőjelet is tartalmazhatnak, a vezérlő-azonosító pedig nem.
	private function role_control_id( $role, $repeater_key ) {
		return 'role_' . $role . '_' . substr( md5( (string) $repeater_key ), 0, 8 );
	}

	// A sor első szöveges almezője alt-szövegnek (a táblázat / címke-érték kártya képeihez);
	// ha nincs ilyen, üres alt: a kép dekoratív.
	private function row_alt( $row, $sub_fields ) {
		foreach ( $sub_fields as $sf ) {
			$type = isset( $sf['type'] ) ? $sf['type'] : 'text';
			if ( ! in_array( $type, array( 'text', 'textarea' ), true ) || empty( $sf['key'] ) ) continue;
			$v = isset( $row[ $sf['key'] ] ) ? $row[ $sf['key'] ] : '';
			if ( is_scalar( $v ) && trim( (string) $v ) !== '' ) {
				return mb_substr( trim( wp_strip_all_tags( (string) $v ) ), 0, 125 );
			}
		}
		return '';
	}

	// Külső hivatkozás új lapon, rel-lel; a saját oldal hivatkozása marad ugyanabban a lapban.
	private function link_attrs( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( $host && $home && strcasecmp( $host, $home ) !== 0 ) {
			return ' target="_blank" rel="noopener noreferrer"';
		}
		return '';
	}

	// Egy repeater-sorból a szerep-leképezés szerinti kártya-adat. Null, ha a sorból semmi
	// megjeleníthető nem lett (a csak linkből / gomb-feliratból álló sor nem kártya).
	private function build_role_card( $row, $map, $sub_by_key, $settings ) {
		if ( ! is_array( $row ) ) return null;

		$get = function ( $role ) use ( $row, $map ) {
			$k = $map[ $role ];
			if ( $k === '' || ! isset( $row[ $k ] ) ) return '';
			$v = $row[ $k ];
			if ( is_array( $v ) ) $v = implode( ', ', array_filter( $v, 'is_scalar' ) );
			return is_scalar( $v ) ? trim( (string) $v ) : '';
		};

		$title    = $get( 'title' );
		$subtitle = $get( 'subtitle' );
		$image    = $get( 'image' );
		$image    = $image !== '' ? esc_url( $image ) : '';
		$link     = $get( 'link' );
		$link     = $link !== '' ? esc_url( $link ) : '';

		$text_html = '';
		if ( $map['text'] !== '' && isset( $row[ $map['text'] ] ) && $get( 'text' ) !== '' ) {
			// Ugyanaz a típus-szerinti kiírás (richtext: wp_kses; textarea: nl2br), mint a táblázatban.
			$text_html = $this->render_cell_value( $row[ $map['text'] ], $sub_by_key[ $map['text'] ] );
		}

		$label = $get( 'button' );
		if ( $label === '' && ! empty( $settings['role_button_fixed'] ) ) {
			$label = trim( (string) $settings['role_button_fixed'] );
		}

		$player = '';
		$video  = $get( 'video' );
		if ( $video !== '' ) {
			$video_url = esc_url_raw( $video );
			if ( $video_url !== '' ) {
				$player = SZEducate_Video_Embed::player_html( $video_url );
			}
		}

		if ( $title === '' && $subtitle === '' && $image === '' && $text_html === '' && $player === '' ) {
			return null;
		}

		return array(
			'image'    => $image,
			'title'    => $title,
			'subtitle' => $subtitle,
			'text'     => $text_html,
			'link'     => $link,
			'label'    => $label,
			'player'   => $player,
			'sample'   => false,
		);
	}

	// Az Elementor szerkesztő előnézetéhez: mintakártyák a beállított szerepekből, ha a
	// szerkesztett oldalnak (még) nincs ilyen adata.
	private function sample_role_cards( $map, $settings ) {
		$cards = array();
		for ( $i = 1; $i <= 3; $i++ ) {
			$cards[] = array(
				'image'    => '',
				'title'    => $map['title'] !== '' ? 'Minta cím ' . $i : '',
				'subtitle' => $map['subtitle'] !== '' ? 'Minta alcím' : '',
				'text'     => $map['text'] !== '' ? 'Minta szöveg, amely a kártya törzsében jelenik meg.' : '',
				'link'     => '#',
				'label'    => $map['link'] !== '' ? ( ! empty( $settings['role_button_fixed'] ) ? trim( (string) $settings['role_button_fixed'] ) : ( $map['button'] !== '' ? 'Gomb' : '' ) ) : '',
				'player'   => '',
				'sample'   => true,
				'sample_image' => $map['image'] !== '',
				'sample_video' => $map['video'] !== '',
			);
		}
		return $cards;
	}

	private function render_role_cards( $settings, $field_key, $sub_fields ) {
		$is_edit = \Elementor\Plugin::$instance->editor->is_edit_mode();

		$sub_by_key = array();
		foreach ( $sub_fields as $sf ) {
			if ( ! empty( $sf['key'] ) ) $sub_by_key[ $sf['key'] ] = $sf;
		}

		$map = array();
		foreach ( $this->card_roles() as $role => $label ) {
			$cid       = $this->role_control_id( $role, $field_key );
			$k         = ! empty( $settings[ $cid ] ) ? (string) $settings[ $cid ] : '';
			$map[ $role ] = isset( $sub_by_key[ $k ] ) ? $k : '';
		}

		if ( count( array_filter( $map ) ) === 0 ) {
			if ( $is_edit ) {
				echo '<div style="background:#f0f0f1; padding:10px; border:1px dashed #ccc; text-align:center;">SZEducate Kártyák<br><small>Rendeld hozzá a repeater almezőit a szerepekhez (Kép, Cím, Szöveg…) a beállításokban.</small></div>';
			}
			return;
		}

		$rows    = array();
		$post_id = get_the_ID();
		if ( $post_id && get_post_type( $post_id ) === 'sz_course' ) {
			require_once SZEDUCATE_PLUGIN_DIR . 'includes/class-szeducate-client.php';
			$data = SZEducate_Client::get_course_data_for_post( $post_id );
			if ( is_array( $data ) && isset( $data[ $field_key ] ) && is_array( $data[ $field_key ] ) ) {
				$rows = $data[ $field_key ];
			}
		}

		$cards = array();
		foreach ( $rows as $row ) {
			$card = $this->build_role_card( $row, $map, $sub_by_key, $settings );
			if ( $card !== null ) $cards[] = $card;
		}

		if ( empty( $cards ) ) {
			if ( $is_edit ) {
				// Előnézet: mintakártyákkal látszik a beállított elrendezés.
				echo '<div style="background:#f0f0f1; padding:6px 10px; border:1px dashed #ccc; text-align:center; margin-bottom:8px;"><small>Mintakártyák – ehhez az oldalhoz nincs adat ebben a listában.</small></div>';
				$cards = $this->sample_role_cards( $map, $settings );
			} else {
				if ( ! empty( $settings['empty_text'] ) ) {
					echo '<div class="sz-repeater-empty">' . esc_html( $settings['empty_text'] ) . '</div>';
				}
				return;
			}
		}

		$mode     = ( isset( $settings['role_mode'] ) && $settings['role_mode'] === 'carousel' ) ? 'carousel' : 'grid';
		$tag      = ( isset( $settings['role_title_tag'] ) && in_array( $settings['role_title_tag'], array( 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'p' ), true ) ) ? $settings['role_title_tag'] : 'h3';
		$autoplay = ( $mode === 'carousel' && ! $is_edit && isset( $settings['role_autoplay'] ) && $settings['role_autoplay'] === 'yes' );
		$arrows   = ( $mode === 'carousel' && isset( $settings['role_arrows'] ) && $settings['role_arrows'] === 'yes' );
		$first_ms = (int) round( max( 0.5, (float) ( isset( $settings['role_first_delay'] ) && $settings['role_first_delay'] !== '' ? $settings['role_first_delay'] : 3 ) ) * 1000 );
		$step_ms  = (int) round( max( 0.5, (float) ( isset( $settings['role_interval'] ) && $settings['role_interval'] !== '' ? $settings['role_interval'] : 2 ) ) * 1000 );

		$this->print_role_cards_assets();

		echo '<div class="szeducate-cards szeducate-cards--' . esc_attr( $mode ) . '"';
		if ( $mode === 'carousel' ) {
			echo ' data-autoplay="' . ( $autoplay ? '1' : '0' ) . '" data-first-delay="' . (int) $first_ms . '" data-interval="' . (int) $step_ms . '"';
		}
		echo '>';
		echo '<div class="szeducate-cards__viewport"><div class="szeducate-cards__track">';

		foreach ( $cards as $c ) {
			$has_media = ( $c['image'] !== '' || $c['player'] !== '' || ! empty( $c['sample_image'] ) || ! empty( $c['sample_video'] ) );
			$has_video = ( $c['player'] !== '' || ! empty( $c['sample_video'] ) );

			$cls = 'szeducate-card';
			if ( $has_media ) $cls .= ' szeducate-card--has-media';
			if ( $has_video ) $cls .= ' szeducate-card--has-video';
			echo '<article class="' . esc_attr( $cls ) . '">';

			if ( $has_media ) {
				$media_cls = 'szeducate-card__media';
				if ( $c['image'] === '' && empty( $c['sample_image'] ) ) $media_cls .= ' szeducate-card__media--video-only';
				echo '<div class="' . esc_attr( $media_cls ) . '">';
				if ( $c['image'] !== '' ) {
					$alt = $c['title'] !== '' ? wp_strip_all_tags( $c['title'] ) : '';
					echo '<img class="szeducate-card__img" src="' . $c['image'] . '" alt="' . esc_attr( $alt ) . '" loading="lazy" decoding="async">';
				} elseif ( ! empty( $c['sample_image'] ) ) {
					echo '<span class="szeducate-card__img szeducate-card__img--sample"></span>';
				}
				if ( $has_video ) {
					$aria = $c['title'] !== '' ? 'Videó lejátszása: ' . wp_strip_all_tags( $c['title'] ) : 'Videó lejátszása';
					echo '<button type="button" class="szeducate-card__play" aria-label="' . esc_attr( $aria ) . '">';
					echo '<svg viewBox="0 0 24 24" width="28" height="28" aria-hidden="true" focusable="false"><path fill="currentColor" d="M8 5v14l11-7z"/></svg>';
					echo '</button>';
					if ( $c['player'] !== '' ) {
						// A lejátszót <template> tartalmazza: a böngésző csak a gombnyomásra tölti be
						// (nem indít iframe-et / külső kérést minden kártyához az oldalbetöltéskor).
						echo '<template class="szeducate-card__player"><div class="szeducate-card__embed">' . $c['player'] . '</div></template>';
					}
				}
				echo '</div>';
			}

			$has_body = ( $c['title'] !== '' || $c['subtitle'] !== '' || $c['text'] !== '' || ( $c['link'] !== '' && $c['label'] !== '' ) );
			if ( $has_body ) {
				echo '<div class="szeducate-card__body">';
				$link_attrs = $c['link'] !== '' ? $this->link_attrs( $c['link'] ) : '';
				if ( $c['title'] !== '' ) {
					$title_html = esc_html( $c['title'] );
					// Ha van link, de nincs gomb-felirat, a cím maga lesz a hivatkozás.
					if ( $c['link'] !== '' && $c['label'] === '' ) {
						$title_html = '<a href="' . $c['link'] . '"' . $link_attrs . '>' . $title_html . '</a>';
					}
					echo '<' . $tag . ' class="szeducate-card__title">' . $title_html . '</' . $tag . '>';
				}
				if ( $c['subtitle'] !== '' ) {
					echo '<p class="szeducate-card__subtitle">' . esc_html( $c['subtitle'] ) . '</p>';
				}
				if ( $c['text'] !== '' ) {
					// Már a típus szerint előállított / wp_kses-szel szűrt markup (render_cell_value).
					echo '<div class="szeducate-card__text">' . $c['text'] . '</div>';
				}
				if ( $c['link'] !== '' && $c['label'] !== '' ) {
					echo '<a class="szeducate-card__btn" href="' . $c['link'] . '"' . $link_attrs . '>' . esc_html( $c['label'] ) . '</a>';
				}
				echo '</div>';
			}

			echo '</article>';
		}

		echo '</div></div>';

		if ( $arrows ) {
			echo '<div class="szeducate-cards__nav">';
			echo '<button type="button" class="szeducate-cards__arrow szeducate-cards__arrow--prev" aria-label="Előző"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M15.4 6 14 4.6 6.6 12 14 19.4 15.4 18 9.4 12z"/></svg></button>';
			echo '<button type="button" class="szeducate-cards__arrow szeducate-cards__arrow--next" aria-label="Következő"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M8.6 6 10 4.6 17.4 12 10 19.4 8.6 18 14.6 12z"/></svg></button>';
			echo '</div>';
		}

		echo '</div>';
	}

	// A kártyák alap-CSS-e és a lejátszó / carousel szkript. Oldalanként (kérésenként) egyszer
	// írjuk ki; a szkript idempotens, és az Elementor szerkesztőben újrarenderelt kártyákat is
	// felveszi (MutationObserver). A CSS :where()-es, azaz 0 specificitású: a téma / sablon
	// globális osztályai és az Elementor stílus-vezérlők mindig felülírják.
	private function print_role_cards_assets() {
		static $printed = false;
		if ( $printed ) return;
		$printed = true;

		echo '<style id="szeducate-cards-css">' . $this->role_cards_css() . '</style>';
		echo '<script id="szeducate-cards-js">' . $this->role_cards_js() . '</script>';
	}

	private function role_cards_css() {
		return <<<'CSS'
:where(.szeducate-cards){--szeducate-cards-cols:3;--szeducate-cards-gap:20px;position:relative;width:100%}
:where(.szeducate-cards__track){display:grid;grid-template-columns:repeat(var(--szeducate-cards-cols),minmax(0,1fr));gap:var(--szeducate-cards-gap)}
:where(.szeducate-card){display:flex;flex-direction:column;min-width:0;overflow:hidden;box-sizing:border-box}
:where(.szeducate-card__media){position:relative;overflow:hidden;aspect-ratio:16/10;background:#e9ebee}
:where(.szeducate-card__media--video-only){background:#1d2327;min-height:180px}
:where(.szeducate-card__img){display:block;width:100%;height:100%;object-fit:cover}
:where(.szeducate-card__img--sample){background:#d5d8dc}
:where(.szeducate-card__body){display:flex;flex-direction:column;flex:1 1 auto;padding:16px;box-sizing:border-box}
:where(.szeducate-card__title){margin:0 0 6px}
:where(.szeducate-card__subtitle){margin:0 0 8px;opacity:.75}
:where(.szeducate-card__text){margin:0 0 12px}
:where(.szeducate-card__btn){display:inline-block;align-self:flex-start;margin-top:auto;padding:8px 16px;border-radius:4px;background:#242943;color:#fff;text-decoration:none}
:where(.szeducate-card__play){position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:64px;height:64px;padding:0;border:0;border-radius:50%;background:rgba(0,0,0,.65);color:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center}
:where(.szeducate-card__play:hover,.szeducate-card__play:focus-visible){background:rgba(0,0,0,.85)}
.szeducate-card__embed{position:absolute;top:0;left:0;width:100%;height:100%}
.szeducate-card__embed iframe,.szeducate-card__embed video{position:absolute;top:0;left:0;width:100%;height:100%;border:0}
.szeducate-card__media.is-playing .szeducate-card__img,.szeducate-card__media.is-playing .szeducate-card__play{display:none}
:where(.szeducate-cards--carousel .szeducate-cards__viewport){overflow:hidden}
:where(.szeducate-cards--carousel .szeducate-cards__track){display:flex;gap:var(--szeducate-cards-gap);transition:transform .5s ease;will-change:transform}
:where(.szeducate-cards--carousel .szeducate-card){flex:0 0 calc((100% - (var(--szeducate-cards-cols) - 1) * var(--szeducate-cards-gap)) / var(--szeducate-cards-cols))}
:where(.szeducate-cards__nav){display:flex;justify-content:flex-end;gap:8px;margin-top:12px}
:where(.szeducate-cards.is-static .szeducate-cards__nav){display:none}
:where(.szeducate-cards__arrow){display:inline-flex;align-items:center;justify-content:center;width:40px;height:40px;padding:0;border:1px solid currentColor;border-radius:50%;background:transparent;color:inherit;cursor:pointer}
@media (prefers-reduced-motion:reduce){:where(.szeducate-cards--carousel .szeducate-cards__track){transition:none}}
CSS;
	}

	private function role_cards_js() {
		return <<<'JS'
(function(){
if(window.szeducateCards){window.szeducateCards.scan();return;}
var reduce=window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches;
function cols(root){var v=parseInt(getComputedStyle(root).getPropertyValue('--szeducate-cards-cols'),10);return v>0?v:1;}
function Carousel(root){
var track=root.querySelector('.szeducate-cards__track');
if(!track)return;
var orig=Array.prototype.slice.call(track.children);
var n=orig.length,i=0,active=false,timer=null,hover=false,focus=false,visible=true,rt=null;
var auto=root.getAttribute('data-autoplay')==='1'&&!reduce;
var first=parseInt(root.getAttribute('data-first-delay'),10)||3000;
var every=parseInt(root.getAttribute('data-interval'),10)||2000;
function stepPx(){return n>1?orig[1].offsetLeft-orig[0].offsetLeft:0;}
function go(k,animate){
track.style.transition=(animate&&!reduce)?'':'none';
track.style.transform='translateX('+(-k*stepPx())+'px)';
i=k;
if(!animate){void track.offsetWidth;}
}
function normalize(){if(i>=n){go(i-n,false);}}
function next(){if(!active)return;normalize();go(i+1,true);if(reduce){normalize();}}
function prev(){if(!active)return;if(i<=0){go(n,false);}go(i-1,true);}
function setup(){
Array.prototype.slice.call(track.querySelectorAll('[data-clone]')).forEach(function(c){track.removeChild(c);});
var c=cols(root);
if(n<=c){active=false;root.classList.add('is-static');track.style.transition='none';track.style.transform='';i=0;return;}
active=true;root.classList.remove('is-static');
for(var k=0;k<c;k++){
var cl=orig[k].cloneNode(true);
cl.setAttribute('data-clone','1');cl.setAttribute('aria-hidden','true');cl.setAttribute('inert','');
Array.prototype.slice.call(cl.querySelectorAll('.szeducate-card__play,template')).forEach(function(x){x.parentNode.removeChild(x);});
track.appendChild(cl);
}
go(Math.min(i,n-1),false);
}
function canRun(){return !hover&&!focus&&visible&&!document.hidden&&!root.classList.contains('is-playing');}
function schedule(ms){
clearTimeout(timer);
if(!auto||!active)return;
timer=setTimeout(function(){
if(!document.body.contains(root))return;
if(canRun()){next();}
schedule(every);
},ms);
}
track.addEventListener('transitionend',function(e){if(e.target===track){normalize();}});
var pv=root.querySelector('.szeducate-cards__arrow--prev'),nx=root.querySelector('.szeducate-cards__arrow--next');
if(pv){pv.addEventListener('click',function(){prev();schedule(every);});}
if(nx){nx.addEventListener('click',function(){next();schedule(every);});}
root.addEventListener('mouseenter',function(){hover=true;});
root.addEventListener('mouseleave',function(){hover=false;});
root.addEventListener('focusin',function(){focus=true;});
root.addEventListener('focusout',function(){focus=false;});
if('IntersectionObserver' in window){new IntersectionObserver(function(es){visible=es[0].isIntersecting;}).observe(root);}
window.addEventListener('resize',function(){clearTimeout(rt);rt=setTimeout(function(){setup();schedule(every);},150);});
setup();
schedule(first);
}
function scan(){
Array.prototype.slice.call(document.querySelectorAll('.szeducate-cards--carousel:not([data-sz-init])')).forEach(function(r){r.setAttribute('data-sz-init','1');Carousel(r);});
}
document.addEventListener('click',function(e){
var b=e.target.closest?e.target.closest('.szeducate-card__play'):null;
if(!b)return;
var media=b.closest('.szeducate-card__media');
var tpl=media?media.querySelector('template.szeducate-card__player'):null;
if(!tpl||media.classList.contains('is-playing'))return;
media.style.height=media.getBoundingClientRect().height+'px';
var frag=tpl.content.cloneNode(true);
var f=frag.querySelector('iframe');
if(f){try{var u=new URL(f.getAttribute('src'),location.href);if(/(youtube|youtu\.be|vimeo)/.test(u.hostname)){u.searchParams.set('autoplay','1');f.setAttribute('src',u.toString());}}catch(x){}}
media.appendChild(frag);
media.classList.add('is-playing');
var v=media.querySelector('video');if(v){try{v.play();}catch(x){}}
var root=media.closest('.szeducate-cards');if(root){root.classList.add('is-playing');}
});
window.szeducateCards={scan:scan};
if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',scan);}else{scan();}
if('MutationObserver' in window){var q=false;new MutationObserver(function(){if(q)return;q=true;requestAnimationFrame(function(){q=false;scan();});}).observe(document.documentElement,{childList:true,subtree:true});}
})();
JS;
	}

	// Egy repeater-sor egy cellájának kiírása az al-mező TÍPUSA szerint (logikus
	// szöveg helyett pl. Igen/Nem a boolean-nak, kattintható link az url-nek).
	private function render_cell_value( $value, $sub_field, $alt = '' ) {
		$type = isset( $sub_field['type'] ) ? $sub_field['type'] : 'text';

		if ( $type === 'boolean' ) {
			return $value ? 'Igen' : 'Nem';
		}

		// "image": a Médiatárból választott kép URL-je (nem attachment ID). Üres / érvénytelen
		// URL-nél nincs kimenet; az esc_url a nem engedélyezett protokollokat is kiszűri.
		if ( $type === 'image' ) {
			$src = is_string( $value ) ? esc_url( $value ) : '';
			return $src !== '' ? '<img src="' . $src . '" alt="' . esc_attr( $alt ) . '" loading="lazy" decoding="async" style="max-width:100%;height:auto;">' : '';
		}

		if ( $type === 'url' && ! empty( $value ) ) {
			return '<a href="' . esc_url( $value ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $value ) . '</a>';
		}

		// "richtext": a Kliens szerkesztő korlátozott HTML-t tárol (szövegközi linkek,
		// félkövér, dőlt). Itt wp_kses a végső védővonal - csak ez a néhány tag mehet ki.
		if ( $type === 'richtext' ) {
			return wp_kses( (string) $value, array(
				'a'      => array( 'href' => array(), 'target' => array(), 'rel' => array(), 'title' => array() ),
				'strong' => array(),
				'b'      => array(),
				'em'     => array(),
				'i'      => array(),
				'br'     => array(),
			) );
		}

		// "textarea": sima szöveg, de a sortöréseket meg akarjuk tartani.
		if ( $type === 'textarea' ) {
			return nl2br( esc_html( (string) $value ) );
		}

		if ( is_array( $value ) ) {
			return esc_html( implode( ', ', $value ) );
		}

		return esc_html( (string) $value );
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		$field_key = ! empty( $settings['repeater_field_key'] ) ? trim( $settings['repeater_field_key'] ) : '';

		if ( empty( $field_key ) ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<div style="background:#f0f0f1; padding:10px; border:1px dashed #ccc; text-align:center;">SZEducate Repeater Widget<br><small>Válassz ki egy Ismétlődő Lista mezőt a beállításokban!</small></div>';
			}
			return;
		}

		$repeater_fields = $this->get_repeater_fields();
		if ( ! isset( $repeater_fields[ $field_key ] ) ) return;
		$sub_fields = ! empty( $repeater_fields[ $field_key ]['sub_fields'] ) ? $repeater_fields[ $field_key ]['sub_fields'] : array();
		if ( empty( $sub_fields ) ) return;

		// Az új, szerepekhez rendelt kártyás elrendezés saját adat-lekéréssel és szerkesztői
		// mintával dolgozik; a régi táblázat / címke-érték kártya ág érintetlen.
		if ( $settings['layout'] === 'role_cards' ) {
			$this->render_role_cards( $settings, $field_key, $sub_fields );
			return;
		}

		$post_id = get_the_ID();
		if ( get_post_type( $post_id ) !== 'sz_course' ) return;

		require_once SZEDUCATE_PLUGIN_DIR . 'includes/class-szeducate-client.php';
		$data = SZEducate_Client::get_course_data_for_post( $post_id );
		if ( ! is_array( $data ) ) return;

		$rows = isset( $data[ $field_key ] ) && is_array( $data[ $field_key ] ) ? $data[ $field_key ] : array();

		if ( empty( $rows ) ) {
			if ( ! empty( $settings['empty_text'] ) ) {
				echo '<div class="sz-repeater-empty">' . esc_html( $settings['empty_text'] ) . '</div>';
			} elseif ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<div style="background:#f0f0f1; padding:10px; border:1px dashed #ccc; text-align:center;">Ehhez a Képzéshez még nincs adat felvéve ebben a listában.</div>';
			}
			return;
		}

		if ( $settings['layout'] === 'cards' ) {
			echo '<div class="sz-repeater-wrapper sz-repeater-cards" style="display:grid; width:100%;">';
			foreach ( $rows as $row ) {
				echo '<div class="sz-repeater-card">';
				foreach ( $sub_fields as $sf ) {
					$val = isset( $row[ $sf['key'] ] ) ? $row[ $sf['key'] ] : '';
					if ( $val === '' || $val === null ) continue;
					echo '<div class="sz-repeater-card-row">';
					echo '<span class="sz-repeater-card-label" style="display:block;">' . esc_html( $sf['label'] ) . '</span>';
					echo '<span class="sz-repeater-card-value" style="display:block;">' . $this->render_cell_value( $val, $sf, $this->row_alt( $row, $sub_fields ) ) . '</span>';
					echo '</div>';
				}
				echo '</div>';
			}
			echo '</div>';
			return;
		}

		// Alap-igazítás: alacsony specificitású, nem scope-olt szabály, hogy az
		// "Oszloponkénti igazítás" Elementor-vezérlők ({{WRAPPER}} .sz-repeater-col-*,
		// magasabb specificitás) felül tudják írni. Az összevont cellák inline
		// !important-ja mindkettőt veri. Csak egyszer írjuk ki (több widget-példány
		// esetén a duplikált szabály ártalmatlan).
		echo '<style>.sz-repeater-th{text-align:left}.sz-repeater-td{vertical-align:top}</style>';

		echo '<div class="sz-repeater-wrapper sz-repeater-table-wrap" style="width:100%; overflow-x:auto;">';
		echo '<table class="sz-repeater-table-el" style="width:100%; border-collapse:collapse;">';

		if ( $settings['show_header'] === 'yes' ) {
			echo '<thead><tr>';
			foreach ( $sub_fields as $sf ) {
				$cls = 'sz-repeater-th ' . $this->col_class( $field_key, $sf['key'] );
				echo '<th class="' . esc_attr( $cls ) . '">' . esc_html( $sf['label'] ) . '</th>';
			}
			echo '</tr></thead>';
		}

		// Függőleges cellaegyesítés: oszloponként KÜLÖN végigmegyünk a sorokon, és a
		// közvetlenül egymás alatt ismétlődő, azonos (nem üres) értékű cellákat
		// rowspan-nal egy cellává vonjuk. $rowspans[oszlop][sor]: >1 = ennyi sort fog
		// át, 1 = önálló cella, 0 = a fölötte lévő egyesített cella "elnyelte".
		$merge = isset( $settings['merge_matching_cells'] ) && $settings['merge_matching_cells'] === 'yes';
		$rowspans = array();
		if ( $merge ) {
			foreach ( $sub_fields as $ci => $sf ) {
				$anchor_row = null;
				$anchor_val = null;
				foreach ( $rows as $ri => $row ) {
					$raw  = isset( $row[ $sf['key'] ] ) ? $row[ $sf['key'] ] : '';
					$norm = is_array( $raw ) ? wp_json_encode( $raw ) : (string) $raw;
					if ( $anchor_row !== null && $norm !== '' && $norm === $anchor_val ) {
						$rowspans[ $ci ][ $ri ] = 0;
						$rowspans[ $ci ][ $anchor_row ]++;
					} else {
						$rowspans[ $ci ][ $ri ] = 1;
						$anchor_row = $ri;
						$anchor_val = $norm;
					}
				}
			}
		}

		echo '<tbody>';
		foreach ( $rows as $index => $row ) {
			$stripe_class = ( $settings['striped_rows'] === 'yes' && $index % 2 === 1 ) ? ' sz-repeater-tr-odd' : '';
			echo '<tr class="sz-repeater-tr' . $stripe_class . '">';
			foreach ( $sub_fields as $ci => $sf ) {
				if ( $merge && isset( $rowspans[ $ci ][ $index ] ) && $rowspans[ $ci ][ $index ] === 0 ) {
					continue; // ezt a cellát a fölötte lévő egyesített cella lefedi
				}
				$val    = isset( $row[ $sf['key'] ] ) ? $row[ $sf['key'] ] : '';
				$span_n = ( $merge && ! empty( $rowspans[ $ci ][ $index ] ) ) ? intval( $rowspans[ $ci ][ $index ] ) : 1;
				$span   = $span_n > 1 ? ' rowspan="' . $span_n . '"' : '';
				// Az összevont (több sort átfogó) cellában a tartalom vízszintesen ÉS
				// függőlegesen is középre - inline !important-tal kényszerítve, hogy az
				// oszloponkénti igazítás-vezérlő se tudja elrontani. A nem összevont
				// cellák az "Oszloponkénti igazítás" vezérlőt (ill. az alap felül/balra
				// szabályt) követik, ezért ott nincs inline stílus.
				$td_style = ( $span_n > 1 )
					? ' style="vertical-align:middle !important;text-align:center !important;"'
					: '';
				$cls = 'sz-repeater-td ' . $this->col_class( $field_key, $sf['key'] );
				echo '<td class="' . esc_attr( $cls ) . '"' . $span . $td_style . '>' . $this->render_cell_value( $val, $sf, $this->row_alt( $row, $sub_fields ) ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody>';

		echo '</table>';
		echo '</div>';
	}
}
