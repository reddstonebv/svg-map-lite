<?php
/**
 * SVG Map Lite - AJAX Handlers
 * Endpoints for admin operations (CSS, SVG parsing, image URLs)
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * AJAX: GET DEFAULT CSS
 * Returns the built-in default CSS
 */
add_action( 'wp_ajax_svgml_get_default_css', 'svgml_ajax_get_default_css' );

function svgml_ajax_get_default_css() {
    check_ajax_referer( 'svgml_admin_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Geen rechten.' );
        return;
    }
    $default_css = <<<'CSS'
/* ── SVG Map Lite – Standaard aanpasbare stijlen ───────────────────────
   Pas deze CSS aan om het info-panel en de kaart op je eigen site te stylen.
   Alle beschikbare klassen staan in het menu Stijlen & CSS → Klassen Referentie.
──────────────────────────────────────────────────────────────────────── */

/* ── CSS VARIABELEN ─────────────────────────────────────────────────── */
:root {
    --svgml-accent:      #cc0000;     /* Accentkleur (rode knoppen, actieve regio's) */
    --svgml-panel-bg:    #ffffff;     /* Achtergrond van het info-panel */
    --svgml-panel-w:     300px;       /* Breedte van het panel naast de kaart */
    --svgml-thumb-ratio: 56.25%;      /* Verhouding thumbnail (56.25% = 16:9) */

    /* Status kleuren – pas aan voor eigen statuskleuren */
    --svgml-status-available-color: #00a32a;
    --svgml-status-rented-color:    #cc0000;
    --svgml-status-reserved-color:  #f0a500;
}

/* ── INFO-PANEL ─────────────────────────────────────────────────────── */
.svgml-panel {
    background: var(--svgml-panel-bg);
    border-radius: 8px;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.12);
    overflow: hidden;
}

/* Panel-titel */
.svgml-panel-title {
    font-size: 14px;
    font-weight: 700;
    color: #1a1a1a;
    letter-spacing: -0.2px;
}

/* ── BLOK: KOPTEKST ─────────────────────────────────────────────────── */
.svgml-heading-value {
    font-size: 16px;
    font-weight: 700;
    color: #1a1a1a;
    line-height: 1.3;
}

/* ── BLOK: PRIJS ────────────────────────────────────────────────────── */
.svgml-price-value {
    font-size: 18px;
    font-weight: 700;
    color: #1a1a1a;
    line-height: 1.2;
}

/* ── BLOK: LINK-KNOP ────────────────────────────────────────────────── */
.svgml-link-btn {
    display: inline-block;
    background: var(--svgml-accent);
    padding: 8px 16px;
    border-radius: 4px;
    font-size: 13px;
    font-weight: 600;
    transition: background 0.15s;
}

.svgml-block-link .svgml-link-btn {
    color: #fff;
    text-decoration: none;
}

.svgml-block-link .svgml-link-btn:hover {
    background: #a80000;
}

/* ── STATUS BADGES ──────────────────────────────────────────────────── */
.svgml-badge {
    display: inline-block;
    padding: 3px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    background: #e8e8e8;
    color: #444;
}

.svgml-badge.svgml-badge-available,
.svgml-badge-beschikbaar {
    background: #e6f4ea;
    color: #00650d;
}

.svgml-badge.svgml-badge-rented,
.svgml-badge-verhuurd {
    background: #fce8e8;
    color: #8a1515;
}

.svgml-badge.svgml-badge-reserved,
.svgml-badge-gereserveerd {
    background: #fff4e5;
    color: #8a5c00;
}

.svgml-badge.svgml-badge-sold,
.svgml-badge-verkocht {
    background: #f0f0f0;
    color: #555;
}

/* ── OVERZICHT LIJST ────────────────────────────────────────────────── */
.svgml-overview-item {
    border-bottom: 1px solid #f0f0f0;
    cursor: pointer;
    transition: background 0.13s;
}

.svgml-overview-item:hover {
    background: #fdf5f5;
}

.svgml-ov-heading {
    font-weight: 600;
    font-size: 13px;
    color: #1a1a1a;
}

.svgml-ov-price {
    font-size: 12px;
    font-weight: 600;
    color: #333;
}
CSS;
    wp_send_json_success( [ 'css' => $default_css ] );
}

/**
 * AJAX: GET IMAGE URL
 * Returns the URL of an attachment by ID
 */
add_action( 'wp_ajax_svgml_get_image_url', 'svgml_ajax_get_image_url' );

function svgml_ajax_get_image_url() {
    check_ajax_referer( 'svgml_admin_nonce', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Geen rechten.' );
        return;
    }

    $attachment_id = intval( $_POST['attachment_id'] ?? 0 );
    if ( ! $attachment_id ) {
        wp_send_json_error( 'Geen geldig attachment ID.' );
        return;
    }

    $url = wp_get_attachment_url( $attachment_id );
    if ( ! $url ) {
        wp_send_json_error( 'Afbeelding niet gevonden.' );
        return;
    }

    wp_send_json_success( [ 'url' => $url ] );
}

/**
 * Parset één SVG-bestand uit de mediabibliotheek naar een lijst regio-ID's.
 * Gedeeld door de AJAX-handler hieronder en door de opslag van de SVG-lagen in
 * settings.php, zodat beide exact dezelfde regels gebruiken.
 *
 * @param  int $attachment_id  WP attachment ID van de SVG.
 * @return array|WP_Error      [ 'ids' => string[], 'ignorable' => string[] ] of een WP_Error
 *                             met een Nederlandse foutmelding. 'ignorable' zijn de ID's
 *                             binnen defs/clipPath/mask/gradients/pattern/symbol; die telt de
 *                             uniciteitscheck over lagen niet mee (zie svgml_find_duplicate_ids()).
 */
function svgml_parse_svg_ids( $attachment_id ) {
    // Alleen echte SVG-bijlagen accepteren (het plan eiste dit; de mediakiezer filtert
    // alleen aan de clientkant).
    if ( 'image/svg+xml' !== get_post_mime_type( $attachment_id ) ) {
        return new WP_Error( 'svgml_not_svg', 'Het gekozen bestand is geen SVG-bestand.' );
    }

    $file_path = get_attached_file( $attachment_id );

    if ( ! $file_path || ! file_exists( $file_path ) ) {
        return new WP_Error( 'svgml_missing', 'SVG-bestand niet gevonden op de server.' );
    }

    $svg_content = file_get_contents( $file_path );

    if ( ! $svg_content ) {
        return new WP_Error( 'svgml_empty', 'SVG-bestand is leeg of kon niet worden gelezen.' );
    }

    // LIBXML_PARSEHUGE: een ingesloten foto (data-URL in één attribuut) kan groter
    // zijn dan de standaardgrens van libxml (10 MB); zonder deze vlag faalt het lezen.
    $svg_xml = simplexml_load_string( $svg_content, 'SimpleXMLElement', LIBXML_NOERROR | LIBXML_PARSEHUGE );

    if ( ! $svg_xml ) {
        return new WP_Error( 'svgml_invalid', 'SVG kon niet worden verwerkt. Is het een geldig SVG-bestand?' );
    }

    $ids = [];
    svgml_extract_ids_from_svg( $svg_xml, $ids );

    if ( empty( $ids ) ) {
        return new WP_Error( 'svgml_no_ids', 'Geen elementen met een id-attribuut gevonden. Voeg id\'s toe aan je SVG-vlakken.' );
    }

    $ignorable = [];
    svgml_extract_defs_ids( $svg_xml, $ignorable );

    return [
        'ids'       => array_values( array_unique( $ids ) ),
        'ignorable' => array_values( array_unique( $ignorable ) ),
    ];
}

/**
 * AJAX: PARSE SVG
 * Extracts ID attributes from an uploaded SVG file
 * Now receives map_id to save IDs to post meta
 *
 * Optionele POST-param 'layer_index' (SVG-lagen): dan wordt er NIETS naar meta
 * geschreven en geeft de handler alleen de ID's terug (voorbeeld/duplicaatcontrole).
 * De definitieve opslag gebeurt bij het opslaan van het Instellingen-formulier.
 * Zonder 'layer_index' werkt de handler exact zoals vroeger.
 */
add_action( 'wp_ajax_svgml_parse_svg', 'svgml_ajax_parse_svg' );

function svgml_ajax_parse_svg() {

    check_ajax_referer( 'svgml_admin_nonce', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Geen rechten om dit uit te voeren.' );
        return;
    }

    $attachment_id = intval( $_POST['attachment_id'] ?? 0 );
    $map_id = intval( $_POST['map_id'] ?? 0 );
    $is_layer_preview = isset( $_POST['layer_index'] ) && '' !== $_POST['layer_index'];

    if ( ! $attachment_id ) {
        wp_send_json_error( 'Geen geldig attachment ID meegestuurd.' );
        return;
    }

    $parsed = svgml_parse_svg_ids( $attachment_id );

    if ( is_wp_error( $parsed ) ) {
        wp_send_json_error( $parsed->get_error_message() );
        return;
    }

    $ids = $parsed['ids'];

    // Laag-voorbeeld: niets opslaan, alleen terugsturen.
    if ( $is_layer_preview ) {
        wp_send_json_success( [
            'ids'       => $ids,
            'ignorable' => $parsed['ignorable'],
            'count'     => count( $ids ),
        ] );
        return;
    }

    // Save to post meta if map_id provided, otherwise use options (for backward compat)
    if ( $map_id ) {
        update_post_meta( $map_id, '_svgml_svg_attachment_id', $attachment_id );
        update_post_meta( $map_id, '_svgml_svg_ids', $ids );
    } else {
        update_option( 'svgml_svg_attachment_id', $attachment_id );
        update_option( 'svgml_svg_ids', $ids );
    }

    wp_send_json_success( [
        'ids'   => $ids,
        'count' => count( $ids ),
    ] );
}

/**
 * Helper function: extract ID attributes from SVG recursively
 */
function svgml_extract_ids_from_svg( $element, &$ids ) {

    $attrs = $element->attributes();

    if ( isset( $attrs['id'] ) ) {
        $id = trim( (string) $attrs['id'] );

        $skip = [ '', 'svg', 'svg1', 'layer1', 'Layer_1' ];

        if ( ! empty( $id ) && ! in_array( $id, $skip ) ) {
            $ids[] = $id;
        }
    }

    foreach ( $element->children() as $child ) {
        svgml_extract_ids_from_svg( $child, $ids );
    }
}

/**
 * Verzamelt de ID's van elementen die BINNEN een definitie-container staan
 * (defs, clipPath, mask, linearGradient, radialGradient, pattern, symbol),
 * inclusief die container zelf. Dat zijn geen klikbare regio's, maar
 * ontwerptools (Figma/Illustrator) geven ze in elke export dezelfde naam
 * (bijv. "clip0"). Alleen gebruikt door de uniciteitscheck over lagen; de lijst
 * regio-ID's (svgml_extract_ids_from_svg) blijft ongewijzigd.
 *
 * @param SimpleXMLElement $element
 * @param array            $ids      Wordt gevuld (by reference).
 * @param bool             $inside   True zodra we in een definitie-container zitten.
 */
function svgml_extract_defs_ids( $element, &$ids, $inside = false ) {
    $containers = [ 'defs', 'clippath', 'mask', 'lineargradient', 'radialgradient', 'pattern', 'symbol' ];

    // Lokale naam zonder namespace-prefix, kleine letters.
    $name   = strtolower( $element->getName() );
    $inside = $inside || in_array( $name, $containers, true );

    if ( $inside ) {
        $attrs = $element->attributes();
        if ( isset( $attrs['id'] ) ) {
            $id = trim( (string) $attrs['id'] );
            if ( '' !== $id ) $ids[] = $id;
        }
    }

    foreach ( $element->children() as $child ) {
        svgml_extract_defs_ids( $child, $ids, $inside );
    }
}

/**
 * Zoekt ID's die in 2 of meer lagen voorkomen (dezelfde regel als de
 * duplicaat-check bij polygonen in polygon-editor.js: tenzij Multi-View aan
 * staat is een dubbel ID over lagen heen niet toegestaan).
 * ID's uit definitie-containers (zie svgml_extract_defs_ids) tellen niet mee.
 *
 * @param  array $layers  Lijst van [ 'ids' => string[], 'ignorable' => string[] ].
 * @return string[]       De dubbele ID's (leeg = alles uniek).
 */
function svgml_find_duplicate_ids( $layers ) {
    $seen = []; // id => aantal lagen waarin het voorkomt
    foreach ( $layers as $layer ) {
        $relevant = array_diff( $layer['ids'] ?? [], $layer['ignorable'] ?? [] );
        foreach ( array_unique( $relevant ) as $id ) {
            $seen[ $id ] = ( $seen[ $id ] ?? 0 ) + 1;
        }
    }
    return array_keys( array_filter( $seen, function( $n ) { return $n > 1; } ) );
}

/**
 * AJAX: CREATE MAP
 * Creates a new svgml_map CPT post with default meta values
 */
add_action( 'wp_ajax_svgml_create_map', 'svgml_ajax_create_map' );

function svgml_ajax_create_map() {

    check_ajax_referer( 'svgml_admin_nonce', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Geen rechten.' );
        return;
    }

    // Create new post
    $map_id = wp_insert_post( [
        'post_type'   => 'svgml_map',
        'post_status' => 'publish',
        'post_title'  => 'Nieuwe kaart',
    ] );

    if ( is_wp_error( $map_id ) ) {
        wp_send_json_error( 'Kon kaart niet aanmaken: ' . $map_id->get_error_message() );
        return;
    }

    // Set default meta values
    $defaults = [
        'source_type'         => 'svg',
        'svg_attachment_id'   => '',
        'image_attachment_id' => '',
        'polygons'            => [],
        'json_url'            => '',
        'id_mapping'          => [],
        'display_fields'      => [],
        'panel_position'      => 'shortcode',
        'panel_title'         => '',
        'json_id_field'       => 'id',
        'panel_blocks'        => [],
        'filter_fields'       => [],
        'status_field'        => '',
        'status_colors'       => [],
        'status_hex_colors'   => [],
        'status_opacity'      => [],
        'overview_enabled'    => false,
        'overview_blocks'     => [],
        'json_array_key'      => '',
        'layers'              => [],
        'layer_switcher'      => 'buttons',
        'excluded_ids'        => [],
        'poly_stroke_color'   => '#2a9d8f',
        'poly_stroke_width'   => '1',
        'filter_match_color'  => '',
        'filter_dim_color'    => '',
        'panel_bg_color'      => '#ffffff',
        'panel_text_color'    => '#333333',
        'panel_border_radius' => '10',
        'panel_border_color'  => '#cccccc',
        'panel_border_width'  => '0',
        'filter_bg_color'     => '#f5f5f5',
        'filter_text_color'   => '#333333',
        'slider_accent_color' => '#cc0000',
        'input_bg_color'      => '#ffffff',
        'input_text_color'    => '#333333',
        'input_border_color'  => '#cccccc',
        'input_focus_color'   => '#cc0000',
        'status_hex_colors'   => [
            'Beschikbaar' => '#00a32a',
            'Verhuurd'    => '#cc0000',
            'Gereserveerd'=> '#f0a500',
        ],
        'status_colors'       => [
            'Beschikbaar'  => 'beschikbaar',
            'Verhuurd'     => 'verhuurd',
            'Gereserveerd' => 'gereserveerd',
        ],
        'status_opacity'      => [
            'Beschikbaar'  => 100,
            'Verhuurd'     => 100,
            'Gereserveerd' => 100,
        ],
    ];

    foreach ( $defaults as $key => $value ) {
        update_post_meta( $map_id, '_svgml_' . $key, $value );
    }

    $edit_url = admin_url( 'post.php?post=' . $map_id . '&action=edit' );

    wp_send_json_success( [
        'map_id'   => $map_id,
        'edit_url' => $edit_url,
    ] );
}

/**
 * AJAX: DELETE MAP
 * Deletes a svgml_map post
 */
add_action( 'wp_ajax_svgml_delete_map', 'svgml_ajax_delete_map' );

function svgml_ajax_delete_map() {

    check_ajax_referer( 'svgml_admin_nonce', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Geen rechten.' );
        return;
    }

    $map_id = intval( $_POST['map_id'] ?? 0 );
    if ( ! $map_id ) {
        wp_send_json_error( 'Geen kaart ID opgegeven.' );
        return;
    }

    $result = wp_delete_post( $map_id, true ); // true = skip trash

    if ( ! $result ) {
        wp_send_json_error( 'Kon kaart niet verwijderen.' );
        return;
    }

    wp_send_json_success( [
        'message' => 'Kaart verwijderd',
    ] );
}

/**
 * AJAX: EXPORT PANEL SETTINGS
 * Returns the panel builder meta fields for a given map as JSON.
 */
add_action( 'wp_ajax_svgml_export_panel_settings', 'svgml_ajax_export_panel_settings' );

function svgml_ajax_export_panel_settings() {
    check_ajax_referer( 'svgml_admin_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Geen rechten.' );
        return;
    }

    $map_id = intval( $_POST['map_id'] ?? 0 );
    if ( ! $map_id ) {
        wp_send_json_error( 'Geen kaart ID opgegeven.' );
        return;
    }

    $settings = [
        'panel_blocks'          => get_post_meta( $map_id, '_svgml_panel_blocks', true ) ?: [],
        'panel_title'           => get_post_meta( $map_id, '_svgml_panel_title', true ) ?: '',
        'overview_enabled'      => get_post_meta( $map_id, '_svgml_overview_enabled', true ) ?: '',
        'overview_blocks'       => get_post_meta( $map_id, '_svgml_overview_blocks', true ) ?: [],
        'overview_sort_field'   => get_post_meta( $map_id, '_svgml_overview_sort_field', true ) ?: '',
        'overview_sort_order'   => get_post_meta( $map_id, '_svgml_overview_sort_order', true ) ?: 'asc',
        'overview_clickable'    => get_post_meta( $map_id, '_svgml_overview_clickable', true ) ?: '',
    ];

    wp_send_json_success( [ 'settings' => $settings ] );
}

/**
 * AJAX: IMPORT PANEL SETTINGS
 * Applies exported panel settings JSON to a given map.
 */
add_action( 'wp_ajax_svgml_import_panel_settings', 'svgml_ajax_import_panel_settings' );

function svgml_ajax_import_panel_settings() {
    check_ajax_referer( 'svgml_admin_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Geen rechten.' );
        return;
    }

    $map_id = intval( $_POST['map_id'] ?? 0 );
    if ( ! $map_id ) {
        wp_send_json_error( 'Geen kaart ID opgegeven.' );
        return;
    }

    $raw = stripslashes( $_POST['settings'] ?? '' );
    $settings = json_decode( $raw, true );

    if ( ! is_array( $settings ) || ! isset( $settings['panel_blocks'] ) ) {
        wp_send_json_error( 'Ongeldig instellingenbestand.' );
        return;
    }

    $valid_types  = [ 'thumbnail', 'heading', 'badge', 'price', 'text', 'html', 'link', 'divider', 'static_html', 'static_button' ];
    $valid_widths = [ 25, 33, 50, 75, 100 ];

    $blocks = [];
    foreach ( (array) $settings['panel_blocks'] as $b ) {
        if ( ! is_array( $b ) ) continue;
        $type  = sanitize_text_field( $b['type'] ?? 'text' );
        $width = intval( $b['width'] ?? 100 );
        if ( ! in_array( $type, $valid_types, true ) ) continue;
        if ( ! in_array( $width, $valid_widths, true ) ) $width = 100;
        $blocks[] = [
            'field'        => sanitize_text_field( $b['field'] ?? '' ),
            'type'         => $type,
            'label'        => sanitize_text_field( $b['label'] ?? '' ),
            'width'        => $width,
            'html'         => ! empty( $b['html'] ),
            'static_value' => wp_kses_post( $b['static_value'] ?? '' ),
            'prefix'       => sanitize_text_field( $b['prefix'] ?? '' ),
            'suffix'       => sanitize_text_field( $b['suffix'] ?? '' ),
            'label_layout' => in_array( $b['label_layout'] ?? '', [ 'block', 'inline' ] ) ? $b['label_layout'] : 'block',
        ];
    }

    $overview_blocks = [];
    foreach ( (array) ( $settings['overview_blocks'] ?? [] ) as $ob ) {
        if ( ! is_array( $ob ) ) continue;
        $type = sanitize_text_field( $ob['type'] ?? 'text' );
        if ( ! in_array( $type, [ 'heading', 'badge', 'price', 'text', 'link' ], true ) ) continue;
        $overview_blocks[] = [
            'field' => sanitize_text_field( $ob['field'] ?? '' ),
            'type'  => $type,
            'label' => sanitize_text_field( $ob['label'] ?? '' ),
            'html'  => ! empty( $ob['html'] ),
        ];
    }

    // Bekende beperking (bewust niet volledig opgelost, zie projectplan): op een
    // manual-mode kaart kent svgml_ensure_manual_block_keys() een verse, unieke
    // sleutel toe aan elk geïmporteerd blok zonder 'field' — dat dekt het geval
    // waarin de export-JSON, net als het manual-mode-formulier zelf, 'field'
    // leeg liet. Bevat de geïmporteerde JSON echter al een NIET-lege 'field'
    // (bijv. een export van een andere, zelf al gemigreerde kaart), dan blijft
    // die sleutel letterlijk staan — svgml_ensure_manual_block_keys() raakt
    // niet-lege sleutels bewust nooit aan. Zo'n vreemde-kaart-sleutel matcht dan
    // niets in de lokale '_svgml_manual_data'. Het herkoppelen daarvan wordt
    // hier niet gebouwd.
    if ( 'manual' === ( get_post_meta( $map_id, '_svgml_map_mode', true ) ?: 'json' ) ) {
        $blocks = svgml_ensure_manual_block_keys( $blocks, $map_id );
    }

    update_post_meta( $map_id, '_svgml_panel_blocks',        $blocks );
    update_post_meta( $map_id, '_svgml_panel_title',         sanitize_text_field( $settings['panel_title'] ?? '' ) );
    update_post_meta( $map_id, '_svgml_overview_enabled',    ! empty( $settings['overview_enabled'] ) ? '1' : '' );
    update_post_meta( $map_id, '_svgml_overview_blocks',     $overview_blocks );
    update_post_meta( $map_id, '_svgml_overview_sort_field', sanitize_text_field( $settings['overview_sort_field'] ?? '' ) );
    update_post_meta( $map_id, '_svgml_overview_sort_order', in_array( $settings['overview_sort_order'] ?? '', [ 'asc', 'desc' ] ) ? $settings['overview_sort_order'] : 'asc' );
    update_post_meta( $map_id, '_svgml_overview_clickable',  ! empty( $settings['overview_clickable'] ) ? '1' : '' );

    wp_send_json_success();
}

/**
 * AJAX: DUPLICATE MAP
 * Maakt een volledige kopie van een kaart: alle _svgml_-meta (inclusief
 * afbeelding, vlakken, koppeling, uitsluitingen en regiodata) gaat mee.
 * Alleen de titel verschilt ("Kopie van …").
 */
add_action( 'wp_ajax_svgml_duplicate_map', 'svgml_ajax_duplicate_map' );

function svgml_ajax_duplicate_map() {

    check_ajax_referer( 'svgml_admin_nonce', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Geen rechten.' );
        return;
    }

    $source_id = intval( $_POST['map_id'] ?? 0 );
    if ( ! $source_id ) {
        wp_send_json_error( 'Geen kaart ID opgegeven.' );
        return;
    }

    $source = get_post( $source_id );
    if ( ! $source || $source->post_type !== 'svgml_map' ) {
        wp_send_json_error( 'Kaart niet gevonden.' );
        return;
    }

    $new_id = wp_insert_post( [
        'post_type'   => 'svgml_map',
        'post_status' => 'publish',
        'post_title'  => 'Kopie van ' . $source->post_title,
    ] );

    if ( ! $new_id || is_wp_error( $new_id ) ) {
        wp_send_json_error( 'Kon de kaart niet aanmaken.' );
        return;
    }

    // ── Alle _svgml_-meta 1-op-1 kopiëren ──────────────────────────────────
    // Sinds 2.5.4 wordt een duplicaat een VOLLEDIGE kopie: afbeelding/SVG,
    // lagen en getekende vlakken, regio-ID's, koppeling, uitsluitingen en
    // handmatige regiodata komen allemaal mee.
    //
    // Tot en met 2.5.3 stond hier een $clear_keys-lijst die die velden juist
    // leegmaakte. Die redenering ("attachment-ID's zijn niet geldig") hoort bij
    // IMPORT vanaf een andere site — daar verwijst een attachment-ID naar een
    // bestand dat op deze site niet bestaat. Dupliceren gebeurt altijd binnen
    // dezelfde site, dus de ID's zijn hier gewoon geldig. Het leegmaken leverde
    // een vrijwel lege, onbruikbare kaart op.
    //
    // Let op: includes/import-export.php (svgml_handle_import) heeft zijn
    // EIGEN clear-logica. Die blijft bewust staan en deelt geen code met dit.
    //
    // Ook '_svgml_manual_keys_v' (de migratievlag uit manual-field-keys.php)
    // komt via deze prefix-loop mee. Dat is nodig: de gekopieerde blokken
    // hebben al stabiele sleutels, dus de migratie mag op het duplicaat niet
    // opnieuw draaien.
    //
    // Gedeelde referenties zijn er niet: get_post_meta() geeft een kopie van
    // de waarde terug en update_post_meta() schrijft een eigen rij voor
    // $new_id. Een vlak verslepen of een stijl aanpassen in het duplicaat
    // raakt het origineel dus niet. (De afbeelding zelf is wél hetzelfde
    // mediabestand — dat is precies de bedoeling.)
    $all_meta = get_post_meta( $source_id );
    foreach ( $all_meta as $key => $values ) {
        // Alleen meta van deze plugin; WP-interne meta (_edit_lock e.d.) niet.
        if ( strpos( $key, '_svgml_' ) !== 0 ) {
            continue;
        }
        // get_post_meta() zonder key geeft geserialiseerde strings terug;
        // maybe_unserialize() maakt er weer arrays van.
        $value = maybe_unserialize( $values[0] );
        // update_post_meta() haalt intern backslashes weg (wp_unslash). Nu ook
        // regiodata en vlakken meekomen, zou een '\' in tekst of CSS daardoor
        // verdwijnen. wp_slash() vooraf zorgt dat de waarde exact gelijk blijft.
        update_post_meta( $new_id, $key, wp_slash( $value ) );
    }

    wp_send_json_success( [
        'redirect' => admin_url( 'admin.php?page=svgml-settings&map_id=' . $new_id ),
    ] );
}

// ─────────────────────────────────────────────────────────────────────────────
// TOGGLE EXCLUDE (regio uitsluiten/herstellen in "Data per vlak")
// ─────────────────────────────────────────────────────────────────────────────
// Sinds 2.5.3 loopt dit via AJAX. Voorheen postte de knop in de regio-lijst
// (includes/mapping.php) via een eigen <form method="post"> naar dezelfde
// pagina, wat bij elke klik de volledige pagina herlaadde — bij dertig
// vlakken achter elkaar uitsluiten dus dertig herladingen. De knop is nu een
// gewoon <button type="button"> (zie mapping.php), en assets/js/admin.js
// stuurt de klik hierheen. De server-side logica hieronder is verder
// ongewijzigd t.o.v. de oude POST-afhandeling: _svgml_excluded_ids ophalen,
// het svg-id erin of eruit halen, en wegschrijven — de vorm van deze meta
// verandert dus niet.
add_action( 'wp_ajax_svgml_toggle_exclude', 'svgml_ajax_toggle_exclude' );

function svgml_ajax_toggle_exclude() {

    check_ajax_referer( 'svgml_admin_nonce', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Geen rechten.' );
        return;
    }

    $map_id = intval( $_POST['map_id'] ?? 0 );
    if ( ! $map_id ) {
        wp_send_json_error( 'Geen kaart ID opgegeven.' );
        return;
    }

    $svg_id = sanitize_text_field( $_POST['svg_id'] ?? '' );
    if ( '' === $svg_id ) {
        wp_send_json_error( 'Geen regio ID opgegeven.' );
        return;
    }

    $excluded = get_post_meta( $map_id, '_svgml_excluded_ids', true ) ?: [];
    if ( ! is_array( $excluded ) ) {
        $excluded = [];
    }

    if ( in_array( $svg_id, $excluded, true ) ) {
        // Stond al in de lijst → weer terugzetten (niet meer uitgesloten).
        $excluded    = array_values( array_diff( $excluded, [ $svg_id ] ) );
        $is_excluded = false;
    } else {
        // Stond er nog niet in → nu uitsluiten.
        $excluded[]  = $svg_id;
        $is_excluded = true;
    }

    update_post_meta( $map_id, '_svgml_excluded_ids', $excluded );

    // Zelfde cache-invalidatie als bij andere wijzigingen die de gerenderde
    // frontend-HTML of de JSON-cache van deze kaart raken.
    delete_transient( 'svgml_html_' . $map_id );
    delete_transient( 'svgml_json_cache_' . $map_id );

    // Stuur terug of de regio nu wél/niet uitgesloten is, zodat de JS weet
    // welke classes/tekst het op de knop en het regio-item moet zetten.
    wp_send_json_success( [
        'excluded' => $is_excluded,
    ] );
}

/**
 * Hulpfunctie voor de Birdview maker: zet een afbeelding die als data-URL
 * ("data:image/png;base64,....") binnenkomt als bijlage in de mediabibliotheek.
 *
 * @param  string $data_url  De data-URL uit de browser.
 * @param  string $filename  Bestandsnaam zonder extensie.
 * @return int|WP_Error      Het attachment ID, of een WP_Error met Nederlandse melding.
 */
function svgml_birdview_store_image( $data_url, $filename ) {
    // Alleen png, jpeg en webp toestaan; de rest van de string moet geldige base64 zijn.
    if ( ! preg_match( '#^data:image/(png|jpeg|webp);base64,(.+)$#s', $data_url, $m ) ) {
        return new WP_Error( 'svgml_bad_image', 'Ongeldige afbeelding ontvangen.' );
    }
    $ext   = ( 'jpeg' === $m[1] ) ? 'jpg' : $m[1];
    $bytes = base64_decode( $m[2], true ); // true = weiger ongeldige tekens
    if ( false === $bytes || '' === $bytes ) {
        return new WP_Error( 'svgml_bad_image', 'Afbeelding kon niet worden gelezen.' );
    }

    // wp_upload_bits() schrijft het bestand in de uploads-map (met unieke naam).
    $upload = wp_upload_bits( $filename . '.' . $ext, null, $bytes );
    if ( ! empty( $upload['error'] ) ) {
        return new WP_Error( 'svgml_upload', $upload['error'] );
    }

    // Bijlage aanmaken zodat het bestand in de mediabibliotheek staat.
    $att_id = wp_insert_attachment( [
        'post_mime_type' => 'image/' . $m[1],
        'post_title'     => $filename,
        'post_status'    => 'inherit',
    ], $upload['file'] );
    if ( is_wp_error( $att_id ) || ! $att_id ) {
        return new WP_Error( 'svgml_upload', 'Bijlage kon niet worden aangemaakt.' );
    }

    // Thumbnails en afmetingen laten genereren (functie zit in een admin-include).
    require_once ABSPATH . 'wp-admin/includes/image.php';
    wp_update_attachment_metadata( $att_id, wp_generate_attachment_metadata( $att_id, $upload['file'] ) );

    return $att_id;
}

/**
 * Hulpfunctie voor de Birdview maker: schrijft de SVG-tekst naar een bijlage.
 * Met $att_id > 0 wordt dat bestaande bestand overschreven; met 0 komt er een
 * nieuw bestand in de mediabibliotheek.
 *
 * @return int|WP_Error  Het attachment ID van de SVG.
 */
function svgml_birdview_write_svg( $att_id, $svg, $map_id ) {
    $path = $att_id ? get_attached_file( $att_id ) : '';
    if ( $path && file_exists( $path ) && 'image/svg+xml' === get_post_mime_type( $att_id ) ) {
        if ( false === file_put_contents( $path, $svg ) ) {
            return new WP_Error( 'svgml_write', 'SVG-bestand kon niet worden opgeslagen.' );
        }
        return $att_id;
    }

    $upload = wp_upload_bits( 'birdview-kaart-' . $map_id . '.svg', null, $svg );
    if ( ! empty( $upload['error'] ) ) {
        return new WP_Error( 'svgml_upload', $upload['error'] );
    }
    $new_id = wp_insert_attachment( [
        'post_mime_type' => 'image/svg+xml',
        'post_title'     => 'Birdview kaart ' . $map_id,
        'post_status'    => 'inherit',
    ], $upload['file'] );
    if ( is_wp_error( $new_id ) || ! $new_id ) {
        return new WP_Error( 'svgml_upload', 'SVG-bijlage kon niet worden aangemaakt.' );
    }
    return $new_id;
}

/**
 * Leesbare naam van een birdview voor de keuzelijst in de tab: de laagnaam als
 * de SVG een laag van de kaart is, anders "Hoofdafbeelding" of "Niet in gebruik".
 */
function svgml_birdview_label( $map_id, $att_id ) {
    $layers = get_post_meta( $map_id, '_svgml_svg_layers', true );
    if ( is_array( $layers ) && count( $layers ) >= 2 ) {
        foreach ( $layers as $layer ) {
            if ( (int) ( $layer['svg_attachment_id'] ?? 0 ) === (int) $att_id ) {
                return $layer['name'] ?? ( 'Birdview ' . $att_id );
            }
        }
        return 'Birdview ' . $att_id . ' (niet in gebruik)';
    }
    if ( (int) get_post_meta( $map_id, '_svgml_svg_attachment_id', true ) === (int) $att_id ) {
        return 'Hoofdafbeelding';
    }
    return 'Birdview ' . $att_id . ' (niet in gebruik)';
}

/**
 * Tijdelijke map voor uploads in stukken (zie svgml_ajax_birdview_chunk()).
 * Sommige servers weigeren admin-ajax-verzoeken boven ±1 MB (HTTP 413), terwijl
 * een birdview met foto al snel groter is. De tab stuurt grote velden daarom in
 * stukken; die worden hier achter elkaar in één tijdelijk bestand geplakt.
 */
function svgml_birdview_tmp_path( $token ) {
    $dir = trailingslashit( wp_upload_dir()['basedir'] ) . 'svgml-tmp';
    if ( ! is_dir( $dir ) ) {
        wp_mkdir_p( $dir );
        // Lege index.php: voorkomt dat de map als lijst te bekijken is.
        file_put_contents( $dir . '/index.php', "<?php // Silence is golden.\n" );
    }
    return $dir . '/' . $token . '.part';
}

/**
 * AJAX: één stuk van een groot veld ontvangen.
 * POST: token (32 hex-tekens, door de browser gekozen), index (0, 1, 2 …), data.
 * Stuk 0 begint een nieuw bestand, de rest wordt erachter geplakt.
 */
add_action( 'wp_ajax_svgml_birdview_chunk', 'svgml_ajax_birdview_chunk' );

function svgml_ajax_birdview_chunk() {
    check_ajax_referer( 'svgml_admin_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Geen rechten om dit uit te voeren.' );
    }

    // Het token wordt een bestandsnaam: alleen precies 32 hex-tekens toestaan.
    $token = sanitize_key( $_POST['token'] ?? '' );
    if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
        wp_send_json_error( 'Ongeldig upload-token.' );
    }
    $index = absint( $_POST['index'] ?? 0 );
    $data  = wp_unslash( $_POST['data'] ?? '' );
    $path  = svgml_birdview_tmp_path( $token );

    // Bovengrens per veld, zodat niemand de schijf kan volschrijven.
    if ( $index > 0 && file_exists( $path ) && filesize( $path ) + strlen( $data ) > 150 * MB_IN_BYTES ) {
        wp_send_json_error( 'Bestand is te groot.' );
    }
    if ( false === file_put_contents( $path, $data, $index > 0 ? FILE_APPEND : 0 ) ) {
        wp_send_json_error( 'Tijdelijk bestand kon niet worden geschreven.' );
    }
    wp_send_json_success();
}

/**
 * Leest een veld van de opslaan-aanvraag: uit de tijdelijke stukken als
 * '{veld}_token' is meegestuurd, anders gewoon uit $_POST (kleine aanvragen).
 * Het tijdelijke bestand wordt meteen verwijderd. Ruimt ook oude restanten op
 * van afgebroken uploads (ouder dan een dag).
 */
function svgml_birdview_take_field( $field ) {
    $token = sanitize_key( $_POST[ $field . '_token' ] ?? '' );
    if ( '' === $token ) {
        return wp_unslash( $_POST[ $field ] ?? '' );
    }
    if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
        return '';
    }
    $path  = svgml_birdview_tmp_path( $token );
    $value = file_exists( $path ) ? (string) file_get_contents( $path ) : '';
    if ( file_exists( $path ) ) unlink( $path );

    foreach ( (array) glob( dirname( $path ) . '/*.part' ) as $old ) {
        if ( $old && filemtime( $old ) < time() - DAY_IN_SECONDS ) unlink( $old );
    }
    return $value;
}

/**
 * AJAX: BIRDVIEW OPSLAAN IN KAART ("Gebruik deze SVG")
 *
 * Ontvangt vanuit de tab "Birdview maker" (includes/birdview.php):
 *  - svg          de geëxporteerde SVG (tekst)
 *  - project      JSON met hoeken, vlakken en afdekvlakken
 *  - plan_image / photo_image  alleen als die afbeelding vervangen is (data-URL)
 *    (svg, plan_image en photo_image mogen ook als '{veld}_token' komen: dan zijn
 *    ze eerst in stukken geüpload, zie svgml_ajax_birdview_chunk())
 *  - edit_att     de SVG-bijlage die nu in de tool open staat (0 = nieuw)
 *  - as_layer     '1' = als nieuwe laag (verdieping/viewpoint) toevoegen
 *
 * Per SVG-bijlage wordt een eigen project bewaard in de kaart-meta
 * '_svgml_birdview_projects' ( attachment ID => project ), zodat elke laag
 * later apart verder bewerkt kan worden.
 *
 * Drie situaties:
 *  1. as_layer en de kaart heeft al een afbeelding → nieuwe SVG als extra laag.
 *     Een kaart met één bestand wordt daarbij een kaart met lagen: het
 *     bestaande bestand wordt "Laag 1".
 *  2. edit_att is gezet → dat bestand wordt overschreven (de laag of de
 *     hoofdafbeelding waar het bij hoort wordt bijgewerkt).
 *  3. anders → nieuwe SVG wordt de hoofdafbeelding (kan niet bij een kaart met
 *     lagen; dan moet je een laag kiezen of het vinkje aanzetten).
 */
add_action( 'wp_ajax_svgml_birdview_save', 'svgml_ajax_birdview_save' );

function svgml_ajax_birdview_save() {
    check_ajax_referer( 'svgml_admin_nonce', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Geen rechten om dit uit te voeren.' );
    }

    $map_id = intval( $_POST['map_id'] ?? 0 );
    if ( ! $map_id || 'svgml_map' !== get_post_type( $map_id ) ) {
        wp_send_json_error( 'Onbekende kaart.' );
    }

    // ── SVG controleren ──────────────────────────────────────────────────────
    // wp_unslash(): WordPress voegt backslashes toe aan $_POST; die halen we weg.
    // Alle velden meteen inlezen: zo worden tijdelijke stukken altijd opgeruimd,
    // ook als het opslaan hieronder met een foutmelding stopt.
    $svg         = svgml_birdview_take_field( 'svg' );
    $image_input = [
        'plan'  => svgml_birdview_take_field( 'plan_image' ),
        'photo' => svgml_birdview_take_field( 'photo_image' ),
    ];
    if ( '' === trim( $svg ) || ! simplexml_load_string( $svg, 'SimpleXMLElement', LIBXML_NOERROR | LIBXML_PARSEHUGE ) ) {
        wp_send_json_error( 'De SVG is leeg of ongeldig.' );
    }
    // De tool maakt alleen <image>, <g>, <polygon> en <path>. Scripts, event-
    // attributen (onclick=…) of javascript:-links horen er nooit in; die weigeren
    // we, omdat de SVG later inline op de website komt.
    if ( preg_match( '/<script|<foreignObject|\son[a-z]+\s*=|javascript:/i', $svg ) ) {
        wp_send_json_error( 'De SVG bevat niet-toegestane onderdelen.' );
    }

    // ── Project controleren ──────────────────────────────────────────────────
    $project = json_decode( wp_unslash( $_POST['project'] ?? '' ), true );
    if ( ! is_array( $project ) ) {
        wp_send_json_error( 'Projectgegevens ontbreken.' );
    }

    $projects = get_post_meta( $map_id, '_svgml_birdview_projects', true );
    if ( ! is_array( $projects ) ) $projects = [];

    $edit_att = absint( $_POST['edit_att'] ?? 0 );
    if ( $edit_att && ! isset( $projects[ $edit_att ] ) ) {
        $edit_att = 0; // onbekend: behandelen als nieuw
    }
    $as_layer = ! empty( $_POST['as_layer'] ) && '0' !== $_POST['as_layer'];

    $layers     = get_post_meta( $map_id, '_svgml_svg_layers', true );
    $layers     = is_array( $layers ) ? $layers : [];
    $has_layers = count( $layers ) >= 2;
    $main_att   = (int) get_post_meta( $map_id, '_svgml_svg_attachment_id', true );

    // Is edit_att een laag van deze kaart? (index in $layers, of -1)
    $edit_layer_index = -1;
    foreach ( $layers as $li => $layer ) {
        if ( $edit_att && (int) ( $layer['svg_attachment_id'] ?? 0 ) === $edit_att ) {
            $edit_layer_index = $li;
        }
    }

    // ── Bepalen wat er moet gebeuren (zie de drie situaties hierboven) ──────
    if ( $as_layer && ( $main_att || $has_layers ) ) {
        $mode = 'new_layer';
    } elseif ( $edit_att && $has_layers && $edit_layer_index < 0 ) {
        wp_send_json_error( 'Deze birdview hoort niet (meer) bij een laag van de kaart. Vink "Voeg toe als nieuwe verdieping of viewpoint" aan.' );
    } elseif ( $edit_att ) {
        $mode = $has_layers ? 'overwrite_layer' : 'overwrite_main';
    } elseif ( $has_layers ) {
        wp_send_json_error( 'Deze kaart heeft meerdere lagen. Vink "Voeg toe als nieuwe verdieping of viewpoint" aan, of kies hierboven een bestaande birdview.' );
    } else {
        $mode = 'replace_main';
    }

    // ── Project opbouwen: alleen de bekende onderdelen bewaren ──────────────
    // Afbeeldingen die niet vervangen zijn, nemen we over uit het project dat
    // open stond (zo deelt een nieuw viewpoint de plattegrond met het origineel).
    $base  = $edit_att ? $projects[ $edit_att ] : [];
    $clean = [];
    foreach ( [ 'planCorners', 'photoCorners', 'photoRoofCorners', 'boxes', 'covers', 'levels' ] as $key ) {
        $clean[ $key ] = ( isset( $project[ $key ] ) && is_array( $project[ $key ] ) ) ? $project[ $key ] : [];
    }
    // Uitsnede: [x, y, breedte, hoogte] in foto-pixels, of geen.
    $clean['crop'] = ( isset( $project['crop'] ) && is_array( $project['crop'] ) && 4 === count( $project['crop'] ) )
        ? array_map( 'floatval', array_values( $project['crop'] ) ) : null;
    $old_images = [];
    foreach ( [ 'plan', 'photo' ] as $kind ) {
        $meta_key = $kind . '_attachment_id';
        $clean[ $meta_key ] = (int) ( $base[ $meta_key ] ?? 0 );

        $data_url = $image_input[ $kind ];
        if ( '' === $data_url ) continue;

        $new_img = svgml_birdview_store_image( $data_url, 'birdview-' . $map_id . '-' . $kind );
        if ( is_wp_error( $new_img ) ) {
            wp_send_json_error( $new_img->get_error_message() );
        }
        if ( $clean[ $meta_key ] ) $old_images[] = $clean[ $meta_key ];
        $clean[ $meta_key ] = $new_img;
    }

    // ── Foto-verwijzing invullen ─────────────────────────────────────────────
    // De tab stuurt de SVG met de plaatshouder __SVGML_PHOTO__ in plaats van de
    // foto zelf; hier wordt dat de URL van de foto in de mediabibliotheek.
    if ( false !== strpos( $svg, '__SVGML_PHOTO__' ) ) {
        $photo_url = $clean['photo_attachment_id'] ? wp_get_attachment_url( $clean['photo_attachment_id'] ) : '';
        if ( ! $photo_url ) {
            wp_send_json_error( 'De birdview-foto ontbreekt. Upload de foto opnieuw.' );
        }
        $svg = str_replace( '__SVGML_PHOTO__', esc_url( $photo_url ), $svg );
    }

    // ── SVG-bestand schrijven ────────────────────────────────────────────────
    // Bij overschrijven hetzelfde bestand, anders een nieuw bestand.
    $target = svgml_birdview_write_svg( in_array( $mode, [ 'overwrite_layer', 'overwrite_main' ], true ) ? $edit_att : 0, $svg, $map_id );
    if ( is_wp_error( $target ) ) {
        wp_send_json_error( $target->get_error_message() );
    }
    $parsed = svgml_parse_svg_ids( $target );
    if ( is_wp_error( $parsed ) ) {
        wp_send_json_error( $parsed->get_error_message() );
    }

    $notice = '';

    if ( 'overwrite_main' === $mode || 'replace_main' === $mode ) {
        // ── Eén bestand: de kaart wijst naar deze SVG ────────────────────────
        update_post_meta( $map_id, '_svgml_source_type', 'svg' );
        update_post_meta( $map_id, '_svgml_svg_attachment_id', $target );
        update_post_meta( $map_id, '_svgml_svg_ids', $parsed['ids'] );
    } else {
        // ── Lagen: zelfde opbouw als settings.php bij het opslaan van SVG-lagen ──
        if ( 'new_layer' === $mode ) {
            if ( ! $has_layers ) {
                // Kaart met één bestand wordt een kaart met lagen; het huidige
                // bestand wordt de eerste laag.
                $first  = svgml_parse_svg_ids( $main_att );
                $layers = [ [
                    'name'              => 'Laag 1',
                    'svg_attachment_id' => $main_att,
                    'ids'               => is_wp_error( $first ) ? [] : $first['ids'],
                ] ];
            }
            $layers[] = [
                'name'              => 'Birdview ' . ( count( $layers ) + 1 ),
                'svg_attachment_id' => $target,
                'ids'               => $parsed['ids'],
            ];
        } else {
            $layers[ $edit_layer_index ]['ids'] = $parsed['ids'];
        }

        // Dezelfde vlakken in meerdere lagen (zelfde gebouw, ander viewpoint)
        // mag alleen met Multi-View. Bij een birdview is dat juist de bedoeling,
        // dus zetten we het aan en melden dat.
        if ( '1' !== get_post_meta( $map_id, '_svgml_allow_multiview', true )
             && svgml_find_duplicate_ids( $layers ) ) {
            update_post_meta( $map_id, '_svgml_allow_multiview', '1' );
            $notice = ' Multi-View is aangezet, omdat dezelfde vlakken in meerdere lagen staan.';
        }

        $union = [];
        foreach ( $layers as $layer ) {
            $union = array_merge( $union, $layer['ids'] ?? [] );
        }
        update_post_meta( $map_id, '_svgml_source_type', 'svg' );
        update_post_meta( $map_id, '_svgml_svg_layers', array_values( $layers ) );
        // Laag 0 spiegelen naar de legacy-meta (alleen voor legacy, thumb en export).
        update_post_meta( $map_id, '_svgml_svg_attachment_id', $layers[0]['svg_attachment_id'] );
        update_post_meta( $map_id, '_svgml_svg_ids', array_values( array_unique( $union ) ) );
    }

    // ── Automatisch koppelen ─────────────────────────────────────────────────
    // In de Birdview maker krijgen vlakken het feed-ID als naam (box-4391 = het
    // object met id 4391). Vlakken die nog niet gekoppeld zijn, koppelen we
    // daarom meteen; bestaande koppelingen blijven altijd ongemoeid. Alleen bij
    // een JSON-kaart (handmatige kaarten gebruiken geen koppeling).
    if ( 'manual' !== get_post_meta( $map_id, '_svgml_map_mode', true ) ) {
        $mapping = get_post_meta( $map_id, '_svgml_id_mapping', true );
        if ( ! is_array( $mapping ) ) $mapping = [];
        $linked = 0;
        foreach ( $parsed['ids'] as $svg_id ) {
            if ( isset( $mapping[ $svg_id ] ) || ! preg_match( '/^box-(.+)$/', $svg_id, $m ) ) continue;
            $mapping[ $svg_id ] = sanitize_text_field( $m[1] );
            $linked++;
        }
        if ( $linked ) {
            update_post_meta( $map_id, '_svgml_id_mapping', $mapping );
            delete_transient( 'svgml_json_cache_' . $map_id );
            $notice .= ' ' . $linked . ' vlakken automatisch gekoppeld aan het feed-ID uit hun naam.';
        }
    }

    // ── Project bewaren onder deze SVG ───────────────────────────────────────
    $projects[ $target ] = $clean;
    update_post_meta( $map_id, '_svgml_birdview_projects', $projects );
    update_post_meta( $map_id, '_svgml_birdview_svg_id', $target ); // laatst bewerkt = standaard in de tab

    // Vervangen afbeeldingen opruimen, maar alleen als geen enkel project ze
    // nog gebruikt (viewpoints delen vaak dezelfde plattegrond).
    $in_use = [];
    foreach ( $projects as $p ) {
        $in_use[] = (int) ( $p['plan_attachment_id'] ?? 0 );
        $in_use[] = (int) ( $p['photo_attachment_id'] ?? 0 );
    }
    foreach ( array_unique( $old_images ) as $old ) {
        if ( ! in_array( $old, $in_use, true ) ) wp_delete_attachment( $old, true );
    }

    // Gecachte frontend-HTML weggooien, anders zie je de oude kaart nog.
    delete_transient( 'svgml_html_' . $map_id );

    // Namen van alle birdviews opnieuw meegeven: een kaart met één bestand die
    // net lagen kreeg, heeft van "Hoofdafbeelding" nu "Laag 1" gemaakt.
    $labels = [];
    foreach ( array_keys( $projects ) as $pid ) {
        $labels[ $pid ] = svgml_birdview_label( $map_id, $pid );
    }

    wp_send_json_success( [
        'labels'  => $labels,
        'att_id'  => $target,
        'label'   => svgml_birdview_label( $map_id, $target ),
        'mode'    => $mode,
        'count'   => count( $parsed['ids'] ),
        'notice'  => $notice,
    ] );
}
