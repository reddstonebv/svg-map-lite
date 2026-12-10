<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Settings page for SVG Map Lite
 * Extracted from svg-map-lite.php with multi-map support
 */

function svgml_render_settings_page( $map_id ) {

    // Process the form if it has been submitted (POST request)
    if ( isset( $_POST['svgml_settings_nonce'] ) ) {

        // ── DIAGNOSTIC LOGGING ────────────────────────────────────────────
        // Log the incoming POST data to verify the data pipeline
        $layers_json_length = strlen( $_POST['svgml_layers_json'] ?? '' );
        $image_id = intval( $_POST['svgml_image_attachment_id'] ?? 0 );
        error_log( sprintf(
            '[SVG Map Lite] Saving Map ID %d | Layers JSON: %d bytes | Image ID: %d',
            $map_id,
            $layers_json_length,
            $image_id
        ) );

        // Verify the nonce to prevent CSRF (Cross-Site Request Forgery)
        if ( ! wp_verify_nonce( $_POST['svgml_settings_nonce'], 'svgml_save_settings' ) ) {
            echo '<div class="notice notice-error"><p>Beveiligingsfout. Vernieuw de pagina en probeer opnieuw.</p></div>';
        } else {
            // esc_url_raw() removes dangerous characters from a URL but preserves
            // special characters that are valid in URLs (& % ? etc.)
            $json_url = esc_url_raw( trim( $_POST['svgml_json_url'] ?? '' ) );
            update_post_meta( $map_id, '_svgml_json_url', $json_url );

            // sanitize_text_field() removes HTML tags, extra whitespace, and dangerous characters
            $id_field = sanitize_text_field( $_POST['svgml_json_id_field'] ?? 'id' );
            if ( empty( $id_field ) ) {
                $id_field = 'id'; // Default value if empty
            }
            update_post_meta( $map_id, '_svgml_json_id_field', $id_field );

            // JSON Array Key: manual override for nested JSON structures.
            // E.g. if objects are in { "spaces": [...] }, enter 'spaces' here.
            // Leave empty = plugin tries to find array automatically.
            $array_key = sanitize_key( $_POST['svgml_json_array_key'] ?? '' );
            update_post_meta( $map_id, '_svgml_json_array_key', $array_key );
            // Clear cache so new array key takes effect immediately
            delete_transient( 'svgml_json_cache_' . $map_id );
            delete_transient( 'svgml_html_'       . $map_id );

            // ── Source type: 'svg' or 'image' (image + polygons) ─────────────
            // Determines which mode the plugin uses: an SVG file or an
            // image with drawn polygons. Default = 'svg'.
            $source_type = sanitize_text_field( $_POST['svgml_source_type'] ?? 'svg' );
            if ( ! in_array( $source_type, [ 'svg', 'image' ], true ) ) {
                $source_type = 'svg';
            }
            update_post_meta( $map_id, '_svgml_source_type', $source_type );

            // ── Kaartmodus wijzigen (JSON-feed ↔ Handmatige invoer) ───────────
            // '_svgml_map_mode' werd voorheen alleen bij het aanmaken van de kaart
            // geschreven (svg-map-lite.php, svgml_handle_overview_actions()). Hier
            // maken we het ook achteraf wisselbaar, vanaf het Instellingen-tabblad.
            // We schrijven UITSLUITEND '_svgml_map_mode' zelf: '_svgml_manual_data',
            // '_svgml_panel_blocks', '_svgml_filter_fields' en '_svgml_overview_blocks'
            // blijven ongemoeid, zodat terugschakelen altijd mogelijk blijft zonder
            // dat er ooit stilzwijgend data verdwijnt. De getekende vlakken
            // ('_svgml_layers' / '_svgml_svg_ids') zijn toch al modus-onafhankelijk.
            $old_map_mode = get_post_meta( $map_id, '_svgml_map_mode', true ) ?: 'json';
            $new_map_mode = sanitize_text_field( $_POST['svgml_map_mode'] ?? $old_map_mode );
            if ( ! in_array( $new_map_mode, [ 'json', 'manual' ], true ) ) {
                // Whitelist, zelfde patroon als hierboven bij '_svgml_source_type':
                // een onverwachte waarde negeren we in plaats van hem op te slaan.
                $new_map_mode = $old_map_mode;
            }
            if ( $new_map_mode !== $old_map_mode ) {
                update_post_meta( $map_id, '_svgml_map_mode', $new_map_mode );

                // De gecachte frontend-output (HTML + JSON) is modus-specifiek
                // (andere veldnamen/labels) en moet na een moduswissel dus opnieuw
                // opgebouwd worden — zelfde transients als overal elders in dit
                // bestand na een wijziging die de frontend-output raakt.
                delete_transient( 'svgml_json_cache_' . $map_id );
                delete_transient( 'svgml_html_'       . $map_id );

                if ( 'manual' === $new_map_mode ) {
                    // Laat de bestaande eenmalige migratie (includes/manual-field-keys.php)
                    // meteen draaien in plaats van te wachten op de eerstvolgende keer dat
                    // een editor-tab geladen wordt (die migratie loopt normaal via de
                    // admin_init-hook, en die is voor DIT request al gepasseerd terwijl
                    // '_svgml_map_mode' toen nog op de oude waarde stond). De functie is
                    // zelf volledig veilig om hier aan te roepen: ze stopt meteen als
                    // '_svgml_manual_keys_v' al gezet is, en zet die vlag ook meteen als
                    // er niets te migreren valt (lege of al-gemigreerde '_svgml_panel_blocks').
                    //
                    // Let op: op een kaart die van json naar manual wisselt staat
                    // '_svgml_panel_blocks' meestal niet leeg — gewone velden hebben dan al
                    // een JSON-veldnaam als 'field' (die blijven ongemoeid), maar divider-,
                    // static_html- en static_button-blokken zijn in json-modus altijd MET
                    // een lege 'field' opgeslagen (zie panel-builder.php, $static_types).
                    // Die krijgen hier alsnog een 'mf_...'-sleutel toegekend. Omdat
                    // '_svgml_manual_data' op zo'n kaart nog leeg is, valt er niets te
                    // hernoemen — dit is dus altijd veilig, nooit destructief.
                    //
                    // Blijvend gevolg (geen bug): wisselt een kaart later opnieuw json →
                    // manual nadat '_svgml_manual_keys_v' al op 1 staat, dan draait deze
                    // migratie niet nogmaals. Is er dan ondertussen in json-modus een
                    // nieuw divider/static-blok bijgekomen, dan houdt dat blok een lege
                    // 'field' en valt terug op de positionele 'manual_field_{i}'-sleutel.
                    // Onschuldig: alleen divider/static_html/static_button-blokken kunnen
                    // hierin terechtkomen, en panel-renderer.js gebruikt voor die types
                    // uitsluitend 'static_value' — er wordt dan geen veldopzoeking gedaan,
                    // dus een verschuivende positionele sleutel raakt nooit een zichtbare
                    // waarde. 'mf_...' is dus niet de enige geldige vorm van een manual-
                    // veldsleutel; een JSON-veldnaam of 'manual_field_{i}' zijn beide even
                    // geldig als 'field'-waarde.
                    if ( function_exists( 'svgml_migrate_manual_block_keys' ) ) {
                        svgml_migrate_manual_block_keys( $map_id );
                    }
                }
                // Wissel NAAR json: hier niets migreren. De auto-sync verderop in deze
                // functie (JSON-modus, leest '_svgml_map_mode' opnieuw uit de database)
                // vult '_svgml_id_mapping' vanzelf zodra deze pagina wordt opgeslagen
                // terwijl de modus al op 'json' staat en de feed bereikbaar is.
            }

            // If an SVG attachment ID also came through the hidden field
            $attachment_id = intval( $_POST['svgml_svg_attachment_id'] ?? 0 );
            if ( $attachment_id ) {
                update_post_meta( $map_id, '_svgml_svg_attachment_id', $attachment_id );
            }

            // ── SVG-LAGEN (alleen bij bron 'svg') ───────────────────────────────
            // Het verborgen veld 'svgml_svg_layers_json' bevat per rij { name,
            // svg_attachment_id }. Alleen als het veld meegestuurd is (een oud,
            // vóór de update geladen formulier heeft het niet) raken we de meta aan.
            // Image-modus laat '_svgml_svg_layers' volledig met rust.
            if ( 'svg' === $source_type && isset( $_POST['svgml_svg_layers_json'] ) ) {
                $raw_rows = json_decode( stripslashes( $_POST['svgml_svg_layers_json'] ), true );
                $rows     = []; // alleen rijen mét een bruikbaar bestand
                if ( is_array( $raw_rows ) ) {
                    foreach ( $raw_rows as $raw_row ) {
                        $row_att = intval( $raw_row['svg_attachment_id'] ?? 0 );
                        if ( ! $row_att ) continue;
                        $row_name = sanitize_text_field( $raw_row['name'] ?? '' );
                        if ( '' === $row_name ) $row_name = 'Laag ' . ( count( $rows ) + 1 );
                        $rows[] = [ 'name' => $row_name, 'svg_attachment_id' => $row_att ];
                    }
                }

                if ( count( $rows ) < 2 ) {
                    // Terug naar één (of geen) laag: de lagenmeta leegmaken, dan is
                    // de kaart weer een gewone legacy-kaart. Heeft de enige rij een
                    // bestand, dan wordt '_svgml_svg_ids' opnieuw uit dát bestand
                    // opgebouwd (anders bleef de unie van de oude lagen staan).
                    update_post_meta( $map_id, '_svgml_svg_layers', [] );
                    if ( 1 === count( $rows ) ) {
                        $single = svgml_parse_svg_ids( $rows[0]['svg_attachment_id'] );
                        if ( ! is_wp_error( $single ) ) {
                            update_post_meta( $map_id, '_svgml_svg_attachment_id', $rows[0]['svg_attachment_id'] );
                            update_post_meta( $map_id, '_svgml_svg_ids', $single['ids'] );
                        }
                    }
                } else {
                    // Meerdere lagen: elk bestand opnieuw parsen op de server (de
                    // ID's uit de browser worden niet vertrouwd).
                    $new_svg_layers = [];
                    $union_ids      = [];
                    $layer_error    = '';
                    foreach ( $rows as $row ) {
                        $parsed = svgml_parse_svg_ids( $row['svg_attachment_id'] );
                        if ( is_wp_error( $parsed ) ) {
                            $layer_error = esc_html( $row['name'] ) . ': ' . esc_html( $parsed->get_error_message() );
                            break;
                        }
                        $new_svg_layers[] = [
                            'name'              => $row['name'],
                            'svg_attachment_id' => $row['svg_attachment_id'],
                            'ids'               => $parsed['ids'],
                            'ignorable'         => $parsed['ignorable'],
                        ];
                        $union_ids = array_merge( $union_ids, $parsed['ids'] );
                    }

                    // Zelfde regel als bij polygonen: een ID mag niet in meerdere
                    // lagen voorkomen, tenzij Multi-View is aangevinkt.
                    $duplicates = [];
                    if ( '' === $layer_error && ! isset( $_POST['svgml_allow_multiview'] ) ) {
                        $duplicates = svgml_find_duplicate_ids( $new_svg_layers );
                    }

                    if ( '' !== $layer_error ) {
                        // De vorige waarde van '_svgml_svg_layers' blijft ongemoeid.
                        echo '<div class="notice notice-error"><p>SVG-lagen niet opgeslagen. ' . $layer_error . '</p></div>';
                    } elseif ( ! empty( $duplicates ) ) {
                        // Ook hier blijft de vorige waarde staan.
                        echo '<div class="notice notice-error"><p>SVG-lagen niet opgeslagen: deze ID\'s staan in meer dan één laag: <strong>'
                            . esc_html( implode( ', ', $duplicates ) )
                            . '</strong>. Maak de ID\'s uniek, of vink "Multi-View toestaan" aan als dit opzettelijk is.</p></div>';
                    } else {
                        // 'ignorable' hoeft niet bewaard te blijven (alleen voor de check).
                        foreach ( $new_svg_layers as &$stored_layer ) {
                            unset( $stored_layer['ignorable'] );
                        }
                        unset( $stored_layer );
                        update_post_meta( $map_id, '_svgml_svg_layers', $new_svg_layers );
                        // Laag 0 spiegelen naar de legacy-meta (alleen voor legacy, thumb en export).
                        update_post_meta( $map_id, '_svgml_svg_attachment_id', $new_svg_layers[0]['svg_attachment_id'] );
                        // '_svgml_svg_ids' = unie van alle lagen (voor mapping, filters e.d.).
                        update_post_meta( $map_id, '_svgml_svg_ids', array_values( array_unique( $union_ids ) ) );
                    }
                }
            }

            // ── ALWAYS save image attachment ID first ─────────────────────────
            // This field is set by JavaScript when the user picks an image
            // from the media library. We save it regardless of the layers
            // system, because the JS upload handler sets this hidden field
            // directly, and the layers JSON might not yet contain it.
            $image_attachment_id = intval( $_POST['svgml_image_attachment_id'] ?? 0 );
            if ( $image_attachment_id ) {
                update_post_meta( $map_id, '_svgml_image_attachment_id', $image_attachment_id );
            }

            // ── MULTI-LAYER SYSTEM ──────────────────────────────────────────────
            // Process the layers JSON data. This hidden field is always present
            // in the form, so we check if it actually contains layer data.
            $raw_layers_str = stripslashes( $_POST['svgml_layers_json'] ?? '[]' );
            $raw_layers     = json_decode( $raw_layers_str, true );
            $clean_layers   = [];
            $all_poly_ids   = []; // For svgml_svg_ids compatibility

            if ( is_array( $raw_layers ) && ! empty( $raw_layers ) ) {
                foreach ( $raw_layers as $layer ) {
                    // Validate layer data
                    $layer_name   = sanitize_text_field( $layer['name'] ?? '' );
                    $layer_img_id = intval( $layer['image_attachment_id'] ?? 0 );
                    $layer_stroke_color = sanitize_hex_color( $layer['stroke_color'] ?? '#2a9d8f' ) ?: '#2a9d8f';
                    $layer_stroke_width = max( 0.5, min( 10, floatval( $layer['stroke_width'] ?? 1 ) ) );
                    $raw_polygons = $layer['polygons'] ?? [];

                    // Give empty layers a default name
                    if ( empty( $layer_name ) ) $layer_name = 'Laag ' . ( count($clean_layers) + 1 );

                    $clean_polygons = [];
                    if ( is_array( $raw_polygons ) ) {
                        foreach ( $raw_polygons as $poly ) {
                            $poly_id = sanitize_text_field( $poly['id'] ?? '' );
                            $points  = $poly['points'] ?? [];
                            if ( empty( $poly_id ) || ! is_array( $points ) || count( $points ) < 3 ) continue;
                            $clean_points = [];
                            foreach ( $points as $pt ) {
                                $x = floatval( $pt['x'] ?? 0 );
                                $y = floatval( $pt['y'] ?? 0 );
                                $clean_points[] = [ 'x' => round( $x, 6 ), 'y' => round( $y, 6 ) ];
                            }
                            $clean_polygons[] = [ 'id' => $poly_id, 'points' => $clean_points ];
                            $all_poly_ids[] = $poly_id;
                        }
                    }

                    $clean_layers[] = [
                        'name'                => $layer_name,
                        'image_attachment_id' => $layer_img_id,
                        'polygons'            => $clean_polygons,
                        'stroke_color'        => $layer_stroke_color,
                        'stroke_width'        => (string) $layer_stroke_width,
                    ];
                }
            }

            // If layers JSON was empty but we DO have an image, create a
            // default single layer so the image persists after save.
            // This handles the case where the user just uploaded an image
            // but hasn't drawn any polygons yet.
            if ( empty( $clean_layers ) && $image_attachment_id ) {
                $stroke_color = sanitize_hex_color( $_POST['svgml_poly_stroke_color'] ?? '' ) ?: '#2a9d8f';
                $stroke_width = max( 0.5, min( 10, floatval( $_POST['svgml_poly_stroke_width'] ?? 1 ) ) );
                $clean_layers = [ [
                    'name'                => 'Laag 1',
                    'image_attachment_id' => $image_attachment_id,
                    'polygons'            => [],
                    'stroke_color'        => $stroke_color,
                    'stroke_width'        => (string) $stroke_width,
                ] ];
            }

            update_post_meta( $map_id, '_svgml_layers', $clean_layers );
            update_post_meta( $map_id, '_svgml_allow_multiview', isset( $_POST['svgml_allow_multiview'] ) ? '1' : '0' );

            // ── NATIVE AUTO-SYNC POLYGONS TO JSON FEED ───────────────────────
            $map_mode_sync = get_post_meta( $map_id, '_svgml_map_mode', true );
            if ( 'json' === $map_mode_sync && function_exists( 'svgml_get_json_data' ) ) {
                $raw_feed = svgml_get_json_data( $map_id );
                if ( ! empty( $raw_feed ) ) {
                    $id_key_sync = get_post_meta( $map_id, '_svgml_json_id_field', true ) ?: 'id';
                    $id_mapping  = get_post_meta( $map_id, '_svgml_id_mapping', true ) ?: [];

                    // Recursively extract every object/array that contains the ID key
                    $flat_items   = [];
                    $extract_items = function( $data ) use ( &$extract_items, &$flat_items, $id_key_sync ) {
                        if ( is_object( $data ) ) $data = (array) $data;
                        if ( ! is_array( $data ) ) return;
                        if ( isset( $data[ $id_key_sync ] ) && (string) $data[ $id_key_sync ] !== '' ) {
                            $flat_items[] = $data;
                        }
                        foreach ( $data as $value ) {
                            if ( is_array( $value ) || is_object( $value ) ) {
                                $extract_items( $value );
                            }
                        }
                    };
                    $extract_items( $raw_feed );

                    // Build lookup: normalised id-property value → raw value
                    $feed_by_prop = [];
                    foreach ( $flat_items as $item_arr ) {
                        $prop_val = (string) $item_arr[ $id_key_sync ];
                        $feed_by_prop[ strtolower( $prop_val ) ] = $prop_val;
                    }

                    // Match polygons against feed
                    // ponytail: automatisch koppelen geldt alleen voor polygonen (image-modus).
                    // SVG-ID's worden hier bewust NIET automatisch gekoppeld: dat kan bij
                    // bestaande SVG-kaarten handmatige koppelingen overschrijven. Upgrade:
                    // alleen koppelen waar nog geen bestaande koppeling in $id_mapping staat.
                    $new_mappings = [];
                    foreach ( $clean_layers as $layer ) {
                        foreach ( ( $layer['polygons'] ?? [] ) as $poly ) {
                            $poly_id = (string) ( $poly['id'] ?? '' );
                            if ( $poly_id === '' ) continue;
                            $norm = strtolower( $poly_id );
                            if ( isset( $feed_by_prop[ $norm ] ) ) {
                                $new_mappings[ $poly_id ] = $feed_by_prop[ $norm ];
                            }
                        }
                    }

                    if ( ! empty( $new_mappings ) ) {
                        $merged = $id_mapping;
                        foreach ( $new_mappings as $poly_key => $mapped_val ) {
                            $merged[ $poly_key ] = $mapped_val;
                        }
                        update_post_meta( $map_id, '_svgml_id_mapping', $merged );
                        error_log( '[SVG Map Lite] Auto-mapped ' . count( $new_mappings ) . ' polygons to JSON feed.' );
                    }
                }
            }

            // Also save single-layer options for backward compatibility
            if ( ! empty( $clean_layers ) ) {
                $first = $clean_layers[0];
                update_post_meta( $map_id, '_svgml_image_attachment_id', $first['image_attachment_id'] );
                update_post_meta( $map_id, '_svgml_polygons', $first['polygons'] );
                update_post_meta( $map_id, '_svgml_poly_stroke_color', $first['stroke_color'] );
                update_post_meta( $map_id, '_svgml_poly_stroke_width', $first['stroke_width'] );
            }

            // All polygon IDs from all layers for Region Mapping
            if ( 'image' === $source_type && ! empty( $all_poly_ids ) ) {
                update_post_meta( $map_id, '_svgml_svg_ids', array_values( array_unique( $all_poly_ids ) ) );
            }

            // ── Also process standalone polygon JSON (legacy single-layer) ──
            // This handles the svgml_poly_stroke_* hidden fields which are
            // always present and may contain updated values from the editor.
            if ( isset( $_POST['svgml_poly_stroke_color'] ) ) {
                $stroke_color = sanitize_hex_color( $_POST['svgml_poly_stroke_color'] );
                if ( $stroke_color ) {
                    update_post_meta( $map_id, '_svgml_poly_stroke_color', $stroke_color );
                }
            }
            if ( isset( $_POST['svgml_poly_stroke_width'] ) ) {
                $stroke_width = floatval( $_POST['svgml_poly_stroke_width'] );
                $stroke_width = max( 0.5, min( 10, $stroke_width ) );
                update_post_meta( $map_id, '_svgml_poly_stroke_width', (string) $stroke_width );
            }

            // ── CONFIRMATION LOGGING ──────────────────────────────────────────
            // Verify data was persisted to database
            $saved_layers = get_post_meta( $map_id, '_svgml_layers', true );
            $saved_image_id = get_post_meta( $map_id, '_svgml_image_attachment_id', true );
            error_log( sprintf(
                '[SVG Map Lite] Saved successfully | Layers in DB: %d | Image ID in DB: %d',
                is_array( $saved_layers ) ? count( $saved_layers ) : 0,
                $saved_image_id
            ) );

            echo '<div class="notice notice-success is-dismissible"><p>Instellingen opgeslagen!</p></div>';
        }
    }

    // Get current saved values for display in the form
    $svg_attachment_id   = get_post_meta( $map_id, '_svgml_svg_attachment_id', true ) ?: '';
    $svg_url             = $svg_attachment_id ? wp_get_attachment_url( $svg_attachment_id ) : '';
    $svg_ids             = get_post_meta( $map_id, '_svgml_svg_ids', true ) ?: [];
    $json_url            = get_post_meta( $map_id, '_svgml_json_url', true ) ?: '';
    $json_id_field       = get_post_meta( $map_id, '_svgml_json_id_field', true ) ?: 'id';
    $json_array_key      = get_post_meta( $map_id, '_svgml_json_array_key', true ) ?: '';

    // ── Polygon-mode variables ──────────────────────────────────────────────
    $source_type         = get_post_meta( $map_id, '_svgml_source_type', true ) ?: 'svg';
    $image_attachment_id = get_post_meta( $map_id, '_svgml_image_attachment_id', true ) ?: '';
    $image_url           = $image_attachment_id ? wp_get_attachment_url( $image_attachment_id ) : '';
    $polygons            = get_post_meta( $map_id, '_svgml_polygons', true ) ?: [];
    $poly_stroke_color   = get_post_meta( $map_id, '_svgml_poly_stroke_color', true ) ?: '#2a9d8f';
    $poly_stroke_width   = get_post_meta( $map_id, '_svgml_poly_stroke_width', true ) ?: '1';
    $layers              = get_post_meta( $map_id, '_svgml_layers', true ) ?: [];
    $layer_switcher      = get_post_meta( $map_id, '_svgml_layer_switcher', true ) ?: 'buttons';
    $map_mode            = get_post_meta( $map_id, '_svgml_map_mode', true ) ?: 'json';
    $allow_multiview     = get_post_meta( $map_id, '_svgml_allow_multiview', true ) === '1';
    // Opgeslagen SVG-lagen (alleen gevuld bij een kaart met meerdere SVG-lagen).
    $svg_layers_saved    = get_post_meta( $map_id, '_svgml_svg_layers', true );
    if ( ! is_array( $svg_layers_saved ) ) $svg_layers_saved = [];

    ?>
    <div class="wrap svgml-admin-wrap">
        <h1>
            <span class="dashicons dashicons-location-alt"></span>
            SVG Map Lite – Instellingen
        </h1>

        <form method="post" action="">
            <?php
            // wp_nonce_field() generates a hidden input field with the nonce value.
            // The first parameter is the action name, the second is the name of the input field.
            wp_nonce_field( 'svgml_save_settings', 'svgml_settings_nonce' );
            ?>

            <!-- ─── KAARTMODUS (JSON-feed vs Handmatige invoer) ────────────── -->
            <div class="svgml-section">
                <h2>Kaartmodus</h2>
                <p class="svgml-description">
                    Bepaalt of de gegevens per vlak uit een externe JSON-feed komen, of
                    handmatig in de plugin worden ingevoerd. De getekende vlakken zelf
                    (SVG-ID's / polygonen, hierboven) zijn hier volledig onafhankelijk van
                    en blijven bij een wissel altijd gewoon staan.
                </p>
                <table class="form-table">
                    <tr>
                        <th><label for="svgml_map_mode">Databron</label></th>
                        <td>
                            <select id="svgml_map_mode" name="svgml_map_mode"
                                    data-original="<?php echo esc_attr( $map_mode ); ?>">
                                <option value="json"   <?php selected( $map_mode, 'json' ); ?>>JSON-feed</option>
                                <option value="manual" <?php selected( $map_mode, 'manual' ); ?>>Handmatige invoer</option>
                            </select>
                            <div class="notice notice-warning inline" style="margin:10px 0 0; padding:8px 12px;">
                                <p style="margin:0">
                                    <strong>Let op:</strong> na het wisselen van kaartmodus verwijzen de
                                    panelblokken, filters, overzichtsvelden én het statusveld nog naar
                                    veldnamen uit de oude modus, en moeten opnieuw gekozen worden op de
                                    tabbladen "Info Paneel", "Filters" en "Weergave". Zonder dat opnieuw
                                    te kiezen werkt bijvoorbeeld de statuskleur niet meer. De getekende
                                    vlakken blijven wel gewoon staan en gaan niet verloren.
                                </p>
                            </div>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- ─── SECTION 1: MAP SOURCE ─────────────────────────────────── -->
            <div class="svgml-section">
                <h2>1. Map Source</h2>
                <p class="svgml-description">
                    Choose how your map is built: upload an <strong>SVG</strong> with built-in region IDs,
                    or upload a regular <strong>image</strong> (JPG/PNG/WebP) and draw areas on it yourself.
                </p>

                <!-- ── Source type choice ─────────────────────────────────────── -->
                <table class="form-table">
                    <tr>
                        <th>Source Type</th>
                        <td>
                            <fieldset>
                                <label style="display:inline-flex; align-items:center; gap:6px; margin-right:20px; cursor:pointer;">
                                    <input type="radio" name="svgml_source_type" value="svg"
                                        <?php checked( $source_type, 'svg' ); ?>>
                                    <span class="dashicons dashicons-media-code" style="color:var(--svgml-red,#2a9d8f)"></span>
                                    SVG File
                                </label>
                                <label style="display:inline-flex; align-items:center; gap:6px; cursor:pointer;">
                                    <input type="radio" name="svgml_source_type" value="image"
                                        <?php checked( $source_type, 'image' ); ?>>
                                    <span class="dashicons dashicons-format-image" style="color:var(--svgml-red,#2a9d8f)"></span>
                                    Image + Polygons
                                </label>
                            </fieldset>
                            <p class="description">
                                Bij <em>SVG</em> leest de plugin automatisch de ID-attributen uit het bestand.<br>
                                Bij <em>Afbeelding + Polygonen</em> teken je zelf interactieve vlakken over een foto
                                en geef je elk vlak een ID.
                            </p>
                        </td>
                    </tr>
                </table>

                <!-- Multi-View: gedeeld door beide bronnen (polygonen én SVG-lagen).
                     Zelfde id/name als voorheen, dus polygon-editor.js en de opslag
                     ('_svgml_allow_multiview') werken ongewijzigd. -->
                <label style="display:inline-flex;align-items:center;gap:6px;margin:0 0 12px;font-size:13px;">
                    <input type="checkbox" id="svgml-allow-multiview" name="svgml_allow_multiview" value="1"<?php checked( $allow_multiview ); ?>>
                    Multi-View toestaan (dubbele ID's over lagen)
                </label>

                <!-- ── SVG UPLOAD (zichtbaar als source_type = 'svg') ────────── -->
                <div id="svgml-source-svg" class="svgml-source-panel" <?php if ( 'svg' !== $source_type ) echo 'style="display:none"'; ?>>
                    <h3 style="margin:0 0 8px">SVG Bestand</h3>
                    <p class="svgml-description" style="margin-top:0">
                        Upload een SVG waarvan de vlakken/regio's een <code>id</code>-attribuut hebben.
                        Bijv. <code>&lt;path id="amsterdam" .../&gt;</code>
                    </p>
                    <table class="form-table" style="margin-top:0">
                        <tr>
                            <th><label>SVG Bestand</label></th>
                            <td>
                                <!-- Verborgen input voor het WordPress Media attachment-ID -->
                                <input type="hidden"
                                       id="svgml_svg_attachment_id"
                                       name="svgml_svg_attachment_id"
                                       value="<?php echo esc_attr( $svg_attachment_id ); ?>">

                                <!-- Preview van de huidig geselecteerde SVG -->
                                <?php
                                // Een birdview-SVG verwijst naar een losse foto. Een SVG in een <img>
                                // mag van de browser geen andere bestanden laden (dan zie je een
                                // kapot-plaatje-icoon), in een <object> wel.
                                $bv_projects = get_post_meta( $map_id, '_svgml_birdview_projects', true );
                                $is_birdview = is_array( $bv_projects ) && $svg_attachment_id && isset( $bv_projects[ (int) $svg_attachment_id ] );
                                ?>
                                <div id="svgml-svg-preview" class="svgml-svg-preview">
                                    <?php if ( $svg_url && $is_birdview ) : ?>
                                        <object type="image/svg+xml" data="<?php echo esc_url( $svg_url ); ?>" style="width:100%; height:100%; pointer-events:none;" aria-label="Huidig geselecteerde SVG"></object>
                                    <?php elseif ( $svg_url ) : ?>
                                        <img src="<?php echo esc_url( $svg_url ); ?>" alt="Huidig geselecteerde SVG">
                                    <?php else : ?>
                                        <div class="svgml-no-svg">
                                            <span class="dashicons dashicons-format-image"></span>
                                            <p>Nog geen SVG geselecteerd</p>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <?php
                                // Is deze SVG met de Birdview maker gemaakt? Dan staat er een
                                // project voor in '_svgml_birdview_projects' en tonen we een
                                // knop om hem daar verder te bewerken.
                                $birdview_projects = get_post_meta( $map_id, '_svgml_birdview_projects', true );
                                if ( ! is_array( $birdview_projects ) ) $birdview_projects = [];
                                $birdview_link = function( $att_id ) use ( $birdview_projects, $map_id ) {
                                    if ( ! $att_id || ! isset( $birdview_projects[ $att_id ] ) ) return '';
                                    $url = admin_url( 'admin.php?page=svgml-birdview&map_id=' . $map_id . '&bv=' . (int) $att_id );
                                    return '<a href="' . esc_url( $url ) . '" class="button svgml-birdview-edit">Bewerk in Birdview maker</a>';
                                };
                                ?>
                                <div class="svgml-upload-buttons">
                                    <?php echo $birdview_link( (int) $svg_attachment_id ); ?>
                                    <button type="button" id="svgml-upload-btn" class="button button-secondary">
                                        <span class="dashicons dashicons-upload"></span>
                                        <?php echo $svg_url ? 'SVG wijzigen' : 'SVG selecteren'; ?>
                                    </button>
                                    <?php if ( $svg_url ) : ?>
                                        <button type="button" id="svgml-remove-svg" class="button button-link-delete">
                                            SVG verwijderen
                                        </button>
                                    <?php endif; ?>
                                </div>

                                <div id="svgml-ids-status" class="svgml-ids-status">
                                    <?php if ( ! empty( $svg_ids ) ) : ?>
                                        <div class="svgml-status-box svgml-status-success">
                                            <strong>✓ <?php echo count( $svg_ids ); ?> regio's gevonden:</strong>
                                            <code><?php echo esc_html( implode( ', ', $svg_ids ) ); ?></code>
                                            <br>
                                            <a href="<?php echo admin_url( 'admin.php?page=svgml-mapping&map_id=' . $map_id ); ?>">
                                                → Ga naar Regio Koppeling
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    </table>

                    <!-- ── SVG-LAGEN (verdiepingen) ─────────────────────────────────
                         Het bestand hierboven is laag 1. Extra lagen komen hieronder.
                         Met maar één laag verandert er niets aan het gedrag van de kaart.
                         De rijen worden door admin.js naar #svgml_svg_layers_json gezet. -->
                    <h4 style="margin:14px 0 6px">Lagen / verdiepingen (optioneel)</h4>
                    <p class="svgml-description" style="margin-top:0">
                        Geef laag 1 (het bestand hierboven) een naam en voeg extra SVG-bestanden toe
                        om tussen verdiepingen te kunnen wisselen. Elk ID mag maar in één laag voorkomen,
                        tenzij Multi-View is aangevinkt.
                    </p>
                    <p>
                        <label>Naam laag 1:
                            <input type="text" id="svgml-svg-layer0-name" class="regular-text"
                                   placeholder="Bijv. Begane grond"
                                   value="<?php echo esc_attr( $svg_layers_saved[0]['name'] ?? '' ); ?>">
                        </label>
                    </p>
                    <div id="svgml-svg-layer-rows">
                        <?php foreach ( array_slice( $svg_layers_saved, 1 ) as $extra_layer ) :
                            $extra_att  = absint( $extra_layer['svg_attachment_id'] ?? 0 );
                            $extra_file = $extra_att ? basename( (string) get_attached_file( $extra_att ) ) : '';
                        ?>
                            <div class="svgml-svg-layer-row" data-attachment-id="<?php echo esc_attr( $extra_att ); ?>" style="margin:0 0 8px;">
                                <input type="text" class="svgml-svg-layer-name regular-text"
                                       placeholder="Naam van de laag"
                                       value="<?php echo esc_attr( $extra_layer['name'] ?? '' ); ?>">
                                <span class="svgml-svg-layer-file"><?php echo esc_html( $extra_file ); ?></span>
                                <?php echo $birdview_link( $extra_att ); ?>
                                <button type="button" class="button svgml-svg-layer-pick">SVG kiezen</button>
                                <button type="button" class="button button-link-delete svgml-svg-layer-remove">Laag verwijderen</button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <p>
                        <button type="button" id="svgml-add-svg-layer" class="button button-secondary">
                            <span class="dashicons dashicons-plus-alt2"></span> Laag toevoegen
                        </button>
                    </p>
                    <div id="svgml-svg-layers-status"></div>
                    <input type="hidden" id="svgml_svg_layers_json" name="svgml_svg_layers_json" value="">
                </div>

                <!-- ── AFBEELDING + POLYGON EDITOR (zichtbaar als source_type = 'image') ── -->
                <div id="svgml-source-image" class="svgml-source-panel" <?php if ( 'image' !== $source_type ) echo 'style="display:none"'; ?>>
                    <h3 style="margin:0 0 8px">Afbeelding + Polygonen</h3>
                    <p class="svgml-description" style="margin-top:0">
                        Upload een afbeelding (JPG, PNG of WebP) en teken interactieve polygonen.
                        <?php echo ( 'manual' === $map_mode ) ? 'Geef elk vlak een logische naam of uniek ID.' : 'Geef elk vlak een uniek ID dat je later koppelt aan de JSON feed.'; ?>
                    </p>

                    <!-- Knop om een verdieping/viewpoint toe te voegen -->
                    <div class="svgml-add-layer-wrap" style="margin-bottom:8px;">
                        <button type="button" id="svgml-add-layer" class="button button-secondary">
                            <span class="dashicons dashicons-plus-alt2"></span>
                            Voeg verdieping of viewpoint toe
                        </button>
                    </div>

                    <!-- Lagen-tabs: worden dynamisch gevuld door polygon-editor.js -->
                    <div id="svgml-layer-tabs-container"></div>
                    <!-- Waarschuwing bij dubbele polygon-IDs over lagen -->
                    <div id="svgml-duplicate-warning" class="svgml-duplicate-warning" style="display:none"></div>

                    <table class="form-table" style="margin-top:0">
                        <tr>
                            <th><label>Achtergrondafbeelding</label></th>
                            <td>
                                <!-- Verborgen input voor het afbeelding attachment-ID -->
                                <input type="hidden"
                                       id="svgml_image_attachment_id"
                                       name="svgml_image_attachment_id"
                                       value="<?php echo esc_attr( $image_attachment_id ); ?>">

                                <div class="svgml-upload-buttons" style="margin-bottom:12px">
                                    <button type="button" id="svgml-upload-image-btn" class="button button-secondary">
                                        <span class="dashicons dashicons-format-image"></span>
                                        <?php echo $image_url ? 'Afbeelding wijzigen' : 'Afbeelding selecteren'; ?>
                                    </button>
                                    <?php if ( $image_url ) : ?>
                                        <button type="button" id="svgml-remove-image" class="button button-link-delete">
                                            Afbeelding verwijderen
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    </table>

                    <!-- ── Polygon Editor Canvas ───────────────────────────────── -->
                    <div id="svgml-polygon-editor-wrap" class="svgml-polygon-editor-wrap" <?php if ( ! $image_url ) echo 'style="display:none"'; ?>>
                        <div class="svgml-polygon-editor-columns">
                            <div class="svgml-polygon-editor-sidebar">
                                <!-- Toolbar boven het canvas -->
                                <div class="svgml-polygon-toolbar">
                                    <div class="svgml-polygon-actions">
                                        <button type="button" id="svgml-poly-draw" class="button button-primary" title="Nieuw vlak tekenen">
                                            <span class="dashicons dashicons-edit"></span> Teken
                                        </button>
                                        <button type="button" id="svgml-poly-edit" class="button button-secondary" title="Bewerk punten van een vlak – versleep of verwijder punten">
                                            <span class="dashicons dashicons-move"></span> Bewerk punten
                                        </button>
                                    </div>
                                    <span class="svgml-poly-status" id="svgml-poly-status"></span>
                                </div>

                                <div class="svgml-polygon-sidebar-zoom">
                                    <button type="button" id="svgml-zoom-out" class="button button-small" title="Uitzoomen (scroll-wiel of -)">
                                        <span class="dashicons dashicons-minus"></span>
                                    </button>
                                    <span class="svgml-zoom-level" id="svgml-zoom-level">100%</span>
                                    <button type="button" id="svgml-zoom-reset" class="button button-small" title="Reset zoom naar 100%">
                                        1:1
                                    </button>
                                    <button type="button" id="svgml-zoom-in" class="button button-small" title="Inzoomen (scroll-wiel of +)">
                                        <span class="dashicons dashicons-plus-alt2"></span>
                                    </button>
                                </div>

                                <div class="svgml-edit-options">
                                    <div class="svgml-edit-settings">
                                        <label class="svgml-snap-toggle" title="Magnetisch vastklikken aan punten van naastgelegen polygonen">
                                            <input type="checkbox" id="svgml-snap-toggle" checked>
                                            🧲 Vast
                                        </label>
                                    </div>
                                </div>

                                <!-- Vlakkenlijst: overzicht van alle getekende polygonen -->
                                <div class="svgml-polygon-list-wrap">
                                    <h4 style="margin:14px 0 6px">Getekende vlakken</h4>
                                    <table class="wp-list-table widefat fixed striped" id="svgml-polygon-list">
                                        <thead>
                                            <tr>
                                                <th style="width:30%">ID</th>
                                                <th style="width:20%">Punten</th>
                                                <th style="width:50%">Acties</th>
                                            </tr>
                                        </thead>
                                        <tbody id="svgml-polygon-tbody">
                                            <!-- Wordt gevuld door JavaScript -->
                                        </tbody>
                                    </table>
                                    <p class="description" style="margin-top:8px">
                                        <strong>Tips:</strong> Klik op een vlak om het te selecteren.
                                        Gebruik <em>Bewerk punten</em> om hoekpunten te verslepen of te verwijderen
                                        (<span class="svgml-kbd">Backspace</span> op een geselecteerd punt).
                                        Zoom met <span class="svgml-kbd">Ctrl</span>+<span class="svgml-kbd">scroll</span>
                                        of de knoppen. Sleep met de <em>rechtermuisknop</em> om te pannen bij ingezoomde afbeelding.
                                        🧲 Snap klikt punten vast aan naastgelegen vlakken.
                                        Klik op een <em>rand</em> van een polygon in bewerk-modus om een nieuw punt in te voegen.
                                    </p>
                                </div>

                                <?php
                                $poly_count = 0;
                                foreach ( $layers as $layer ) {
                                    foreach ( $layer['polygons'] ?? [] as $p ) {
                                        if ( ! empty( $p['id'] ) ) $poly_count++;
                                    }
                                }
                                if ( $poly_count > 0 ) : ?>
                                <div id="svgml-polygon-ids-status" class="svgml-ids-status" style="margin-top:12px">
                                    <div class="svgml-status-box svgml-status-success">
                                        <strong>✓ <?php echo $poly_count; ?> vlakken getekend</strong>
                                        <?php if ( 'manual' === $map_mode ) : ?>
                                            <p style="margin:6px 0 0; font-size:12px; color:#444; line-height:1.4">
                                                Ga hierna naar de <strong>Paneel Bouwer</strong> om de invulvelden te configureren.
                                            </p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>

                            <div class="svgml-polygon-editor-main">
                                <div id="svgml-polygon-canvas-wrap" style="position:relative; border:1px solid var(--svgml-border,#dce5e3); border-radius:6px; overflow:auto; background:#f5f5f5;">
                                    <canvas id="svgml-polygon-canvas"></canvas>
                                </div>
                                <div class="svgml-polygon-image-overlay">
                                    <div class="svgml-polygon-image-actions">
                                        <button type="button" id="svgml-poly-done" class="button button-secondary" style="display:none" title="Voltooi het huidige vlak">
                                            ✓ Klaar
                                        </button>
                                        <button type="button" id="svgml-poly-cancel" class="button button-secondary" style="display:none" title="Annuleer huidige tekening">
                                            ✕ Annuleer
                                        </button>
                                        <button type="button" id="svgml-poly-delete" class="button svgml-btn-coral" style="display:none" title="Verwijder geselecteerd vlak">
                                            <span class="dashicons dashicons-trash"></span> Verwijder
                                        </button>
                                    </div>
                                    <?php
                                    // Inklapbare "Bediening"-lijst: native <details>/<summary> zodat dit
                                    // ook zonder JS werkt. Standaard dicht (geen 'open' attribuut hier) —
                                    // de open/dicht-stand wordt per gebruiker onthouden in localStorage
                                    // door polygon-editor.js (sleutel 'svgml_controls_open').
                                    ?>
                                    <details class="svgml-polygon-controls-overlay" id="svgml-polygon-controls-overlay">
                                        <summary>Bediening</summary>
                                        <ul>
                                            <li>Klik om punten te plaatsen</li>
                                            <li>Klaar of blijf klikken om af te ronden</li>
                                            <li>Klik op een rand om er een punt aan toe te voegen</li>
                                            <li>Sleep het rode bolletje in het midden om het hele vlak te verplaatsen</li>
                                            <li>Backspace verwijdert een geselecteerd punt</li>
                                            <li>Dubbelklik buiten het vlak om de bewerking af te ronden</li>
                                            <li>Dubbelklik op een ander vlak om dat meteen te bewerken</li>
                                            <li>Ctrl + scroll om te zoomen</li>
                                            <li>Rechts slepen om te pannen</li>
                                        </ul>
                                    </details>
                                </div>
                            </div>
                        </div>


                        <!-- Verborgen veld: JSON met alle polygon-data (legacy single-layer) -->
                        <input type="hidden"
                               id="svgml_polygons_json"
                               name="svgml_polygons_json"
                               value="<?php echo esc_attr( wp_json_encode( $polygons ) ); ?>">

                        <!-- Verborgen veld: JSON met multi-layer data (nieuw) -->
                        <input type="hidden"
                               id="svgml_layers_json"
                               name="svgml_layers_json"
                               value="<?php echo esc_attr( wp_json_encode( $layers ) ); ?>">

                        <!-- Verborgen velden: lijnstijl (worden bijgewerkt door JS bij wijziging) -->
                        <input type="hidden"
                               id="svgml_poly_stroke_color"
                               name="svgml_poly_stroke_color"
                               value="<?php echo esc_attr( get_post_meta( $map_id, '_svgml_poly_stroke_color', true ) ?: '#2a9d8f' ); ?>">
                        <input type="hidden"
                               id="svgml_poly_stroke_width"
                               name="svgml_poly_stroke_width"
                               value="<?php echo esc_attr( get_post_meta( $map_id, '_svgml_poly_stroke_width', true ) ?: '1' ); ?>">

                    </div>
                </div>
            </div>

            <?php if ( 'json' === $map_mode ) : ?>
            <!-- ─── SECTIE 2: JSON FEED ────────────────────────────────── -->
            <div class="svgml-section">
                <h2>2. JSON Feed</h2>
                <p class="svgml-description">
                    Geef de URL op van de externe JSON feed die de object-data bevat.
                </p>

                <table class="form-table">
                    <tr>
                        <th><label for="svgml_json_url">JSON Feed URL</label></th>
                        <td>
                            <input type="url"
                                   id="svgml_json_url"
                                   name="svgml_json_url"
                                   value="<?php echo esc_url( $json_url ); ?>"
                                   class="regular-text"
                                   placeholder="https://example.com/api/objects.json">
                            <p class="description">
                                De plugin haalt deze URL op bij het laden van de shortcode-pagina
                                en slaat het resultaat 5 minuten op in de cache.
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="svgml_json_id_field">ID-veld naam</label></th>
                        <td>
                            <input type="text"
                                   id="svgml_json_id_field"
                                   name="svgml_json_id_field"
                                   value="<?php echo esc_attr( $json_id_field ); ?>"
                                   class="small-text"
                                   placeholder="id">
                            <p class="description">
                                Welk veld in elk JSON-object is het unieke ID?<br>
                                Voorbeeld JSON: <code>{"id": 42, "naam": "Amsterdam"}</code>
                                → vul hier <code>id</code> in.<br>
                                Dit ID koppel je daarna aan een SVG-regio via het menu
                                <em>Regio Koppeling</em>.
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="svgml_json_array_key">Object-array sleutel</label></th>
                        <td>
                            <input type="text"
                                   id="svgml_json_array_key"
                                   name="svgml_json_array_key"
                                   value="<?php echo esc_attr( $json_array_key ); ?>"
                                   class="small-text"
                                   placeholder="(automatisch)">
                            <p class="description">
                                <strong>Laat leeg</strong> voor de meeste feeds — de plugin vindt de objecten dan zelf.<br>
                                Vul alleen iets in als je JSON er zo uitziet:<br>
                                <code>{ "id": 7906, "naam": "Gebouw", "spaces": [ { "id": 1 }, { "id": 2 } ] }</code><br>
                                In dat geval zijn de koppelbare objecten de <em>units in de array</em>, niet het gebouw zelf.
                                Vul dan de sleutelnaam in: <code>spaces</code>.<br>
                                Let op: de ID's in die sub-array zijn dan de ID's die je koppelt aan SVG-regio's.
                            </p>
                        </td>
                    </tr>
                </table>
            </div>
            <?php endif; ?>

            <?php submit_button( 'Instellingen opslaan' ); ?>
        </form>

    </div>

    <?php
    // ── FIX: Override stale svgmlAdmin.layers with freshly-saved data ───────
    // wp_localize_script runs during admin_enqueue_scripts, which fires BEFORE
    // this render function processes the POST save. So after a save, the
    // localized svgmlAdmin.layers still contains the OLD data. We fix this by
    // injecting a footer script that overwrites the layers with the current
    // (post-save) values. Using wp_add_inline_script ensures it runs right
    // after svgml-polygon-editor loads (when svgmlAdmin already exists).
    $fresh_layers   = get_post_meta( $map_id, '_svgml_layers', true ) ?: [];
    $fresh_switcher = get_post_meta( $map_id, '_svgml_layer_switcher', true ) ?: 'buttons';
    $fresh_json_key = get_post_meta( $map_id, '_svgml_json_array_key', true ) ?: '';

    $override_js = 'if(typeof svgmlAdmin!=="undefined"){'
        . 'svgmlAdmin.layers='       . wp_json_encode( $fresh_layers ) . ';'
        . 'svgmlAdmin.layerSwitcher=' . wp_json_encode( $fresh_switcher ) . ';'
        . 'svgmlAdmin.jsonArrayKey='  . wp_json_encode( $fresh_json_key ) . ';'
        . '}';

    // Attach BEFORE polygon-editor so it runs before the editor reads svgmlAdmin.layers.
    // 'before' means this inline script is output immediately before the script tag.
    wp_add_inline_script( 'svgml-polygon-editor', $override_js, 'before' );
    ?>

    <script>
    // ── Extra bevestiging bij het wisselen van kaartmodus ──────────────────
    // De waarschuwingstekst hierboven staat altijd zichtbaar op de pagina,
    // maar een select-veld is makkelijk per ongeluk te wijzigen. Deze
    // jQuery-confirm() vraagt alleen om bevestiging als de gekozen modus
    // daadwerkelijk afwijkt van de modus waarmee de pagina geladen is
    // (opgeslagen in het 'data-original'-attribuut) — bij een gewone opslag
    // zonder moduswissel verschijnt dus geen extra popup.
    jQuery( function( $ ) {
        var $modeSelect = $( '#svgml_map_mode' );
        var originalMode = $modeSelect.data( 'original' );

        $modeSelect.closest( 'form' ).on( 'submit', function( e ) {
            if ( $modeSelect.val() === originalMode ) {
                return; // Geen wissel, geen extra vraag nodig.
            }

            var gekozenLabel = $modeSelect.find( 'option:selected' ).text();
            var bevestigd = window.confirm(
                'Je staat op het punt de kaartmodus te wijzigen naar "' + gekozenLabel + '".\n\n' +
                'Panelblokken, filters, overzichtsvelden en het statusveld verwijzen dan naar ' +
                'veldnamen uit de oude modus en moeten opnieuw gekozen worden.\n' +
                'De getekende vlakken blijven behouden.\n\nDoorgaan?'
            );

            if ( ! bevestigd ) {
                e.preventDefault();
            }
        } );
    } );
    </script>
    <?php
}
