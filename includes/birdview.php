<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Tab "Birdview maker".
 *
 * De tool zelf staat in assets/birdview/index.html en draait hier in een iframe.
 * Waarom een iframe: de tool heeft eigen, globale CSS (body, .pane, .group …) en
 * eigen JavaScript. In een iframe kan dat niet botsen met WordPress-admin of met
 * de rest van de plugin, en hoeven we de tool niet om te bouwen.
 *
 * De knop "Gebruik deze SVG" staat in de tool zelf en roept hier
 * window.svgmlBirdviewSave() aan. Die stuurt alles naar de AJAX-handler
 * 'svgml_birdview_save' (includes/ajax.php), die de SVG in de kaart zet:
 * als hoofdafbeelding, of als nieuwe laag (verdieping/viewpoint).
 *
 * Per SVG bewaren we een eigen project in '_svgml_birdview_projects'
 * ( attachment ID => hoeken, vlakken, afdekvlakken, plattegrond en foto ).
 * Met de keuzelijst bovenaan open je een eerdere birdview weer (?bv=ID).
 */
function svgml_render_birdview_page( $map_id ) {

    $projects = get_post_meta( $map_id, '_svgml_birdview_projects', true );
    if ( ! is_array( $projects ) ) {
        $projects = [];
    }

    // Welke birdview staat open? ?bv=ID uit de keuzelijst, ?bv=0 = nieuw,
    // anders de laatst opgeslagen birdview van deze kaart.
    if ( isset( $_GET['bv'] ) ) {
        $edit_att = absint( $_GET['bv'] );
    } else {
        $edit_att = (int) get_post_meta( $map_id, '_svgml_birdview_svg_id', true );
    }
    if ( ! isset( $projects[ $edit_att ] ) ) {
        $edit_att = 0;
    }
    $project = $edit_att ? $projects[ $edit_att ] : [];

    // De afbeeldingen staan als losse bijlagen in de mediabibliotheek; de tool krijgt
    // alleen hun URL. Ontbreekt een bijlage (verwijderd), dan blijft die URL leeg.
    $plan_url  = ! empty( $project['plan_attachment_id'] )  ? wp_get_attachment_url( (int) $project['plan_attachment_id'] )  : '';
    $photo_url = ! empty( $project['photo_attachment_id'] ) ? wp_get_attachment_url( (int) $project['photo_attachment_id'] ) : '';

    // ?embed=1 zet de tool in embed-modus; de versie voorkomt een oude versie uit de browsercache.
    // draft=map{ID}: sleutel waaronder de tool tussentijds werk in deze browser bewaart.
    $tool_url = add_query_arg(
        [ 'embed' => 1, 'v' => SVGML_VERSION, 'draft' => 'map' . $map_id ],
        SVGML_URL . 'assets/birdview/index.html'
    );
    $base_url = admin_url( 'admin.php?page=svgml-birdview&map_id=' . $map_id );
    ?>
    <div class="svgml-birdview-bar" style="display:flex; align-items:center; gap:12px; margin:12px 0; flex-wrap:wrap;">
        <label style="display:flex; align-items:center; gap:6px;">
            <strong>Birdview:</strong>
            <select id="svgml-birdview-pick">
                <?php foreach ( $projects as $att_id => $unused ) : ?>
                    <option value="<?php echo (int) $att_id; ?>" <?php selected( $att_id, $edit_att ); ?>>
                        <?php echo esc_html( svgml_birdview_label( $map_id, $att_id ) ); ?>
                    </option>
                <?php endforeach; ?>
                <option value="0" <?php selected( 0, $edit_att ); ?>>+ Nieuwe birdview</option>
            </select>
        </label>
        <span id="svgml-birdview-status" style="color:#50575e;">
            "Gebruik deze SVG" (rechtsboven in de tool) zet de SVG in deze kaart. Met het vinkje ernaast komt hij er als nieuwe laag bij.
        </span>
    </div>

    <iframe id="svgml-birdview-frame"
            src="<?php echo esc_url( $tool_url ); ?>"
            style="width:100%; height:calc(100vh - 210px); min-height:600px; border:1px solid #dcdcde; border-radius:8px; background:#fff;"></iframe>

    <script>
    jQuery(function($) {
        var frame   = document.getElementById('svgml-birdview-frame');
        var $status = $('#svgml-birdview-status');
        var $pick   = $('#svgml-birdview-pick');
        var baseUrl = <?php echo wp_json_encode( $base_url ); ?>;
        var editAtt = <?php echo (int) $edit_att; ?>; // de SVG die nu open staat (0 = nieuw)
        var saving  = false;

        // De embed-API die de tool op zijn eigen window zet (zie onderaan index.html).
        function api() {
            return frame.contentWindow && frame.contentWindow.boxmapperEmbed;
        }

        // Zodra de tool geladen is: het project van deze birdview erin zetten.
        // De iframe kan al klaar zijn voordat dit script draait (uit de cache),
        // dus we proberen het meteen én bij het load-event, maar maar één keer.
        var initialised = false;
        function init() {
            if (initialised || !api()) return;
            initialised = true;
            api().setProject(
                <?php echo wp_json_encode( (object) $project ); ?>,
                <?php echo wp_json_encode( $plan_url ?: '' ); ?>,
                <?php echo wp_json_encode( $photo_url ?: '' ); ?>,
                editAtt
            ).then(function(restored) {
                if (restored) {
                    $status.text('Je niet-opgeslagen werk van de vorige keer is teruggezet. Klik "Gebruik deze SVG" om het in de kaart te zetten.');
                }
            });
        }
        frame.addEventListener('load', init);
        init();

        // Andere birdview openen = pagina herladen met ?bv=ID.
        $pick.on('change', function() {
            location.href = baseUrl + '&bv=' + this.value;
        });

        // Stuurt een lange tekst in stukken van 300 kB naar de server (zie
        // svgml_ajax_birdview_chunk in includes/ajax.php). Nodig omdat sommige
        // servers admin-ajax-verzoeken boven ±1 MB weigeren (HTTP 413).
        // Geeft een promise met het token terug ('' bij een lege tekst).
        var CHUNK = 300 * 1024;
        function sendInChunks(text, label) {
            var d = $.Deferred();
            if (!text) return d.resolve('').promise();
            var token = Array.from(crypto.getRandomValues(new Uint8Array(16)), function(b) {
                return ('0' + b.toString(16)).slice(-2);
            }).join('');
            var parts = Math.ceil(text.length / CHUNK), i = 0;
            (function next() {
                if (i >= parts) return d.resolve(token);
                $status.text('Bezig met uploaden: ' + label + ' ' + Math.round(100 * i / parts) + '%');
                $.post(svgmlAdmin.ajaxUrl, {
                    action: 'svgml_birdview_chunk',
                    nonce:  svgmlAdmin.nonce,
                    token:  token,
                    index:  i,
                    data:   text.substr(i * CHUNK, CHUNK)
                }).done(function(res) {
                    if (!res || !res.success) return d.reject((res && res.data) || 'onbekende fout');
                    i++; next();
                }).fail(function(xhr) {
                    d.reject('HTTP ' + xhr.status);
                });
            })();
            return d.promise();
        }

        // opts.asLayer = vinkje "Voeg toe als nieuwe verdieping of viewpoint" in de tool.
        function save(opts) {
            if (saving || !api()) return;
            opts = opts || {};
            // De foto gaat als los bestand mee; de server vult de plaatshouder in met
            // de URL van de foto (zie svgml_ajax_birdview_save). Zo blijft de SVG klein.
            var svg = api().buildSvg({ photoHref: '__SVGML_PHOTO__' }); // toont zelf een melding als er iets ontbreekt
            if (!svg) return;
            var images = api().getChangedImages();

            saving = true;
            var tokens = {};

            // Eerst de grote velden in stukken, daarna één kleine opslaan-aanvraag.
            sendInChunks(svg, 'SVG').then(function(t) {
                tokens.svg = t;
                return sendInChunks(images.plan, 'plattegrond');
            }).then(function(t) {
                tokens.plan = t;
                return sendInChunks(images.photo, 'birdview');
            }).then(function(t) {
                tokens.photo = t;
                $status.text('Bezig met opslaan…');
                return $.post(svgmlAdmin.ajaxUrl, {
                    action:            'svgml_birdview_save',
                    nonce:             svgmlAdmin.nonce,
                    map_id:            svgmlAdmin.mapId,
                    svg_token:         tokens.svg,
                    plan_image_token:  tokens.plan,
                    photo_image_token: tokens.photo,
                    project:           JSON.stringify(api().getProject()),
                    edit_att:          editAtt,
                    as_layer:          opts.asLayer ? 1 : 0
                });
            }).done(function(res) {
                if (!res || !res.success) {
                    $status.text('Opslaan mislukt: ' + ((res && res.data) || 'onbekende fout'));
                    return;
                }
                var d = res.data;
                api().markSaved(d.att_id);
                api().resetAsLayer();

                // Vanaf nu bewerk je de SVG die net is opgeslagen.
                editAtt = d.att_id;
                history.replaceState(null, '', baseUrl + '&bv=' + editAtt);
                var $opt = $pick.find('option[value="' + editAtt + '"]');
                if (!$opt.length) {
                    $opt = $('<option>').val(editAtt);
                    $pick.find('option[value="0"]').before($opt);
                }
                $.each(d.labels, function(id, label) {
                    $pick.find('option[value="' + id + '"]').text(label);
                });
                $pick.val(String(editAtt));

                var what = d.mode === 'new_layer' ? 'Toegevoegd als nieuwe laag "' + d.label + '"'
                                                  : 'Opgeslagen in de kaart (' + d.label + ')';
                $status.text(what + ': ' + d.count + ' vlakken ingelezen. Koppel ze bij Data per vlak.' + d.notice);
            }).fail(function(err) {
                // err = foutmelding uit sendInChunks, of het xhr-object van de laatste aanvraag
                $status.text('Opslaan mislukt: ' + (typeof err === 'string' ? err : 'HTTP ' + err.status));
            }).always(function() {
                saving = false;
            });
        }

        window.svgmlBirdviewSave = save; // aangeroepen door "Gebruik deze SVG" in de tool

        // De Opslaan-knop in de kop van de editor en Ctrl/Cmd+S doen hetzelfde
        // als "Gebruik deze SVG", inclusief het laag-vinkje in de tool.
        function saveFromHeader(e) {
            e.preventDefault();
            var cb = frame.contentDocument && frame.contentDocument.getElementById('asLayer');
            save({ asLayer: !!(cb && cb.checked) });
        }
        $('#svgml-save-btn').on('click', saveFromHeader);
        $(document).on('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 's') saveFromHeader(e);
        });

    });
    </script>
    <?php
}
