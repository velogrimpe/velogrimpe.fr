<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/database/velogrimpe.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/vite.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/map-bundle.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/schema.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/carte_data.php';

$falaises = $mysqli->query("SELECT falaise_altitude, falaise_voletcarto, falaise_bloc, falaise_cotmax, falaise_cotmin, falaise_exposhort1, falaise_exposhort2, falaise_fermee, falaise_gvnb, falaise_id, falaise_latlng, falaise_maa, falaise_nbvoies, falaise_nom FROM falaises WHERE falaise_public >= 1")->fetch_all(MYSQLI_ASSOC);
$villes = $mysqli->query("SELECT ville_id, ville_nom FROM villes ORDER BY ville_nom")->fetch_all(MYSQLI_ASSOC);
// Gares hors topo : rendues depuis le PMTiles (cf. carte.php, addOverlays)
$arrets = carte_charger_arrets($mysqli, false);
$itineraires = carte_charger_itineraires($mysqli);
$accesPieton = carte_charger_acces_pieton($mysqli);

$highlight = $_GET['h'] ?? '';

?>
<!DOCTYPE html>
<html lang="fr" data-theme="velogrimpe">

<head>
  <meta charset="UTF-8" />
  <title>Vélogrimpe.fr</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <!-- Meta tags for SEO and Social Networks -->
  <meta name="robots" content="index, follow">
  <link rel="canonical" href="https://velogrimpe.fr/carte.php" />
  <link rel="alternate" type="application/rss+xml" title="Nouveautes Velogrimpe (falaises et itineraires)"
    href="/feed/nouveautes.xml">
  <meta name="description"
    content="Escalade en mobilité douce à vélo et en train. Découvrez les accès aux falaises, les topos et les informations pratiques pour une sortie vélo-grimpe.">
  <meta property="og:locale" content="fr_FR">
  <meta property="og:title" content="Velogrimpe.fr - Carte des falaises accessibles en vélo et train">
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="Velogrimpe.fr">
  <meta property="og:url" content="https://velogrimpe.fr/carte.php">
  <meta property="og:image" content="https://velogrimpe.fr/images/mw/velogrimpe-social-60.webp">
  <meta property="og:description"
    content="Escalade en mobilité douce à vélo et en train. Découvrez les accès aux falaises, les topos et les informations pratiques pour une sortie vélo-grimpe.">
  <meta name="twitter:image" content="https://velogrimpe.fr/images/mw/velogrimpe-social-60.webp">
  <meta name="twitter:title" content="Velogrimpe.fr - Carte des falaises accessibles en vélo et train">
  <meta name="twitter:description"
    content="Escalade en mobilité douce à vélo et en train. Découvrez les accès aux falaises, les topos et les informations pratiques pour une sortie vélo-grimpe.">

  <!-- MapLibre GL JS + PMTiles + GPX protocol (self-hosted bundle, built
       par frontend/build-map.ts). Bundles maplibre-gl + pmtiles +
       maplibre-gl-vector-text-protocol et pré-enregistre les protocols
       `pmtiles://` et `gpx://`. Le filename inclut la version maplibre
       (résolu via dist/map-bundles.json) → cache long-terme safe. -->
  <?php map_bundle_css('map-maplibre'); ?>
  <?php map_bundle_js('map-maplibre'); ?>

  <?php vite_css('main'); ?>
  <!-- Pageviews -->
  <script async defer src="/js/pv.js"></script>
  <!-- Shared utilities -->
  <script src="/js/utils-global.js?v=3"></script>
  <!-- Velogrimpe Styles -->
  <link rel="stylesheet" href="/global.css" />
  <!-- Vue Component Styles -->
  <?php vite_css('carte-info'); ?>
  <?php vite_css('carte-map-filters'); ?>
  <link rel="stylesheet" href="./index.css" />
  <link rel="manifest" href="./site.webmanifest" />
  <style>
    /* DOM markers: ancres et hover.
       NE PAS définir `position` ici — MapLibre applique `position: absolute`
       via .maplibregl-marker et le pilote via `transform: translate(...)`.
       Override = markers figés. Les .vg-tip enfants restent en position: absolute,
       le parent marker est déjà positioned (containing block OK). */
    .vg-marker {
      cursor: pointer;
    }

    .vg-marker img {
      display: block;
      pointer-events: none;
    }

    /* Ordre d'empilement : arrêts < marqueurs de falaises < labels < marqueur survolé */
    .vg-arret-icon {
      z-index: 1;
    }

    .vg-falaise-el {
      z-index: 2;
    }

    .vg-label {
      pointer-events: none;
      z-index: 5;
      /* labels above plain icon markers by default */
    }

    /* Pour que le tooltip déborde au-dessus des autres markers, on remonte
       le marker entier (chaque marker = stacking context isolé). */
    .vg-marker.vg-marker-focus {
      z-index: 1001;
    }

    /* MapLibre place les corners de controls à z-index:2 par défaut,
       donc nos markers focus (z:1001) leur passent devant. Les markers
       sont des frères des corners dans .maplibregl-map, donc on ne peut
       pas les contenir avec isolation:isolate. Solution : remonter
       explicitement tous les corners au-dessus du focus marker. */
    .maplibregl-ctrl-top-left,
    .maplibregl-ctrl-top-right,
    .maplibregl-ctrl-bottom-left,
    .maplibregl-ctrl-bottom-right {
      z-index: 1500;
    }

    /* .maplibregl-ctrl applique `transform: translate(0)` qui crée un
       containing block pour les descendants absolus → les dropdowns daisyUI
       à l'intérieur du mount Vue se positionnent par rapport à ce mount au
       lieu de leur propre .dropdown parent (gros décalage visible). On
       neutralise le transform + on force position:relative sur les .dropdown
       comme ceinture-bretelles. */
    #vue-map-filters.maplibregl-ctrl {
      transform: none;
      position: relative;
    }

    #vue-map-filters .dropdown {
      position: relative;
    }

    /* MapLibre applique `background-color: rgba(0,0,0,.05)` au :hover de
       tous les <button> dans un .maplibregl-ctrl (specificity 0,3,1) — ça
       masque le fond des boutons daisyUI dans les mounts Vue. On le rend
       inopérant en revertant la valeur sur la cascade. */
    #vue-map-filters button:not(:disabled):hover,
    #vue-info-panel button:not(:disabled):hover {
      background-color: revert-layer;
    }

    .vg-tip {
      position: absolute;
      white-space: nowrap;
      pointer-events: none;
      font-size: 12px;
      z-index: 1000;
    }

    /* Habillage par défaut, ignoré quand un className métier prend le relais
       (vg-station-tooltip / vg-velo-tooltip ont leur propre fond coloré). */
    .vg-tip-default {
      background: white;
      padding: 1px 3px;
      border-radius: 3px;
      box-shadow: 0 1px 3px rgba(0, 0, 0, 0.2);
    }

    /* Popup des points de gares (z6-z8) : même habillage que le tooltip des marqueurs (.vg-tip-default), sans flèche. */
    .vg-gare-popup .maplibregl-popup-content {
      background: white;
      padding: 1px 3px;
      border-radius: 3px;
      box-shadow: 0 1px 3px rgba(0, 0, 0, 0.2);
      font-size: 14px;
      font-weight: 400;
      line-height: 1.25;
      white-space: nowrap;
    }

    .vg-gare-popup .maplibregl-popup-tip {
      display: none;
    }

    .vg-tip.dir-right {
      left: 100%;
      top: 50%;
      transform: translateY(-50%);
      margin-left: 4px;
    }

    .vg-tip.dir-top {
      left: 50%;
      bottom: 100%;
      transform: translateX(-50%);
      margin-bottom: 4px;
    }

    .vg-tip.dir-center {
      left: 50%;
      top: 50%;
      transform: translate(-50%, -50%);
    }

    /* Tooltips d'itinéraires vélo : .vg-velo-tooltip (global.css) ne définit que
       padding/couleurs/font-weight. L'original Leaflet héritait du reste via
       .leaflet-tooltip (border-radius, box-shadow, white-space, font-size).
       On le restitue ici pour matcher le rendu d'origine. */
    .vg-velo-tooltip {
      border-radius: 3px;
      box-shadow: 0 1px 3px rgba(0, 0, 0, 0.4);
      white-space: nowrap;
      font-size: 12px;
      line-height: 1.2;
      padding: 2px 4px;
    }

    /* Sélecteur de couches MapLibre */
    .vg-layer-switcher {
      background: white;
      border-radius: 4px;
      box-shadow: 0 1px 4px rgba(0, 0, 0, 0.3);
      font-size: 13px;
      max-width: 260px;
    }

    .vg-layer-switcher summary {
      list-style: none;
      display: flex;
      align-items: center;
      gap: 6px;
      padding: 5px;
      cursor: pointer;
      user-select: none;
      color: #333;
    }

    .vg-layer-switcher summary::-webkit-details-marker {
      display: none;
    }

    .vg-layer-switcher summary::marker {
      content: "";
    }

    /* État fermé : juste l'icône comme un bouton carré */
    .vg-layer-switcher details:not([open]) .vg-layer-switcher-label {
      display: none;
    }

    /* État ouvert : padding autour de la liste */
    .vg-layer-switcher details[open]>div {
      padding: 0 8px 6px;
    }

    .vg-layer-switcher label {
      display: block;
      padding: 2px 0;
      cursor: pointer;
    }

    .vg-layer-switcher hr {
      margin: 6px 0;
      border: none;
      border-top: 1px solid #eee;
    }

    /* Popups : le rendu MapLibre par défaut (coins à 3px, padding 15px/10px,
       ombre quasi invisible, croix minuscule) est loin de celui de Leaflet
       sur carte.php. On réaligne sur les valeurs de leaflet.css pour que les
       deux cartes soient iso. */
    /* Les popups passent au-dessus de tous les marqueurs (gares z:1, falaises z:2,
       labels z:5), sous le marqueur survolé (1001) et les contrôles (1500). */
    .maplibregl-popup {
      z-index: 1000;
    }

    .maplibregl-popup-content {
      padding: 13px 24px 13px 20px;
      border-radius: 12px;
      box-shadow: 0 3px 14px rgba(0, 0, 0, 0.4);
      color: #333;
      font-size: 1.08333em;
      line-height: 1.3;
      text-align: left;
    }

    /* MapLibre carre le coin côté ancre (border-*-radius: 0) : Leaflet garde
       les 4 coins arrondis, on rétablit. */
    .maplibregl-popup-anchor-top-left .maplibregl-popup-content,
    .maplibregl-popup-anchor-top-right .maplibregl-popup-content,
    .maplibregl-popup-anchor-bottom-left .maplibregl-popup-content,
    .maplibregl-popup-anchor-bottom-right .maplibregl-popup-content {
      border-radius: 12px;
    }

    .maplibregl-popup-close-button {
      width: 24px;
      height: 24px;
      border-radius: 0 12px 0 0;
      font: 16px/24px Tahoma, Verdana, sans-serif;
      color: #757575;
    }

    .maplibregl-popup-close-button:hover,
    .maplibregl-popup-close-button:focus {
      background-color: transparent;
      color: #585858;
    }

    /* Le tip Leaflet est un carré tourné qui porte la même ombre que le
       wrapper ; ici on se contente d'assombrir légèrement le triangle pour
       ne pas laisser un liseré blanc net sous l'ombre du contenu. */
    .maplibregl-popup-tip {
      filter: drop-shadow(0 3px 6px rgba(0, 0, 0, 0.25));
    }
  </style>
  <?php
  vg_jsonld(
    vg_organization(),
    [
      '@type' => 'WebPage',
      'name' => 'Carte des falaises accessibles en vélo et train',
      'url' => VG_BASE . '/carte.php',
      'isPartOf' => ['@id' => VG_BASE . '/#website'],
    ],
    vg_breadcrumb([
      ['name' => 'Accueil', 'url' => '/'],
      ['name' => 'Carte', 'url' => '/carte.php'],
    ])
  );
  ?>
</head>

<body>
  <?php include "./components/header.php"; ?>
  <main class="">
    <div class="relative w-full h-[calc(100dvh-100px)]">
      <!-- Message de secours : derrière la carte, visible seulement si MapLibre ne s'affiche pas -->
      <p id="map-fallback" class="absolute inset-0 flex items-center justify-center text-center p-4">
        <span>
          Un problème pour afficher la carte ?
          <a href="/carte_leaflet.php" class="link link-primary">Utiliser l'ancienne version</a>
          et
          <a href="/contact.php" class="link link-primary">signalez-le nous</a>.
        </span>
      </p>
      <div id="map" class="relative w-full h-full"></div>
    </div>
  </main>
  <style>
    /* Apparition retardée (3 s) pour éviter un flash pendant le chargement normal ;
       une fois la carte opaque, le message reste de toute façon masqué derrière. */
    @keyframes vg-fallback-in { from { opacity: 0; } to { opacity: 1; } }
    #map-fallback { opacity: 0; animation: vg-fallback-in 0.3s ease 3s forwards; }
  </style>
  <?php include "./components/footer.php"; ?>
</body>

<script>
  function isSamsungInternet() { return navigator.userAgent.includes("SamsungBrowser"); }

  // ============================================================
  // Constantes
  // ============================================================
  const iconSize = 30;
  const defaultMarkerSize = iconSize;
  const itinerairesColors = ["indianRed", "tomato", "teal", "paleVioletRed", "mediumSlateBlue", "lightSalmon", "fireBrick", "crimson", "purple", "hotPink", "mediumOrchid"];
  // Trace GPX d'un accès à pied : trait gris-bleu (celui de l'ancien trait droit), tooltip = distance si connue.
  // Tooltip : durée de marche si km, D+ et D- sont renseignés (sinon distance) + icône de pas
  const piedGpxOpts = (acces) => ({ lineColor: "#334155", tipClass: "pieton", tipText: pied_tooltip_html({ km: acces.km, dplus: acces.dplus, dmoins: acces.dmoins }) });
  const halo = "[text-shadow:-1px_-1px_0_#fff,1px_-1px_0_#fff,-1px_1px_0_#fff,1px_1px_0_#fff,0_1px_0_#fff,0_-1px_0_#fff,1px_0_0_#fff,-1px_0_0_#fff]";

  const falaiseIconUrl = (closed, bloc) =>
    closed ? "/images/map/icone_falaisefermee_carte.png"
      : bloc === "1" ? "/images/map/icone_falaise_carte_bloc.png"
        : bloc === "2" ? "/images/map/icone_falaise_carte_psychobloc.png"
          : "/images/map/icone_falaise_carte.png";

  const gpx_path = (it) => it.velo_id + "_" + it.velo_depart + "_" + it.velo_arrivee + "_" + (it.velo_varianteformate || "") + ".gpx";

  // [lat,lng] string from DB -> [lng,lat] tuple for MapLibre
  const lngLat = (s) => { const [la, ln] = s.split(",").map(parseFloat); return [ln, la]; };
  const bboxOf = (pts) => {
    let w = Infinity, s = Infinity, e = -Infinity, n = -Infinity;
    pts.forEach(([ln, la]) => { if (ln < w) w = ln; if (ln > e) e = ln; if (la < s) s = la; if (la > n) n = la; });
    return [[w, s], [e, n]];
  };

  // ============================================================
  // Basemaps (raster)
  // ============================================================
  const BASEMAPS = {
    Landscape: { url: "https://a.tile.thunderforest.com/landscape/{z}/{x}/{y}.png?apikey=e6b144cfc47a48fd928dad578eb026a6", maxzoom: 19, attribution: '<a href="http://www.thunderforest.com/outdoors/" target="_blank">Thunderforest</a>, <a href="http://osm.org/copyright" target="_blank">OSM contributors</a>' },
    OpenCycleMap: { url: "https://a.tile.thunderforest.com/cycle/{z}/{x}/{y}.png?apikey=e6b144cfc47a48fd928dad578eb026a6", maxzoom: 19, attribution: '<a href="http://www.thunderforest.com/opencyclemap/" target="_blank">Thunderforest</a>, <a href="http://osm.org/copyright" target="_blank">OSM contributors</a>' },
    IGNv2: { url: "https://data.geopf.fr/wmts?SERVICE=WMTS&REQUEST=GetTile&VERSION=1.0.0&LAYER=GEOGRAPHICALGRIDSYSTEMS.PLANIGNV2&STYLE=normal&FORMAT=image/png&TILEMATRIXSET=PM&TILEMATRIX={z}&TILEROW={y}&TILECOL={x}", maxzoom: 19, attribution: "IGN-F/Geoportail" },
    Satellite: { url: "https://data.geopf.fr/wmts?&REQUEST=GetTile&SERVICE=WMTS&VERSION=1.0.0&STYLE=normal&TILEMATRIXSET=PM&FORMAT=image/jpeg&LAYER=ORTHOIMAGERY.ORTHOPHOTOS&TILEMATRIX={z}&TILEROW={y}&TILECOL={x}", maxzoom: 18, attribution: "IGN-F/Geoportail" },
    Outdoors: { url: "https://a.tile.thunderforest.com/outdoors/{z}/{x}/{y}.png?apikey=e6b144cfc47a48fd928dad578eb026a6", maxzoom: 19, attribution: '<a href="http://www.thunderforest.com/outdoors/" target="_blank">Thunderforest</a>, <a href="http://osm.org/copyright" target="_blank">OSM contributors</a>' },
    Tranports: { url: "https://a.tile.thunderforest.com/tranport/{z}/{x}/{y}.png?apikey=e6b144cfc47a48fd928dad578eb026a6", maxzoom: 19, attribution: '<a href="http://www.thunderforest.com/tranport/" target="_blank">Thunderforest</a>, <a href="http://osm.org/copyright" target="_blank">OSM contributors</a>' },
  };
  let currentBasemap = "Landscape";

  // Les protocoles `pmtiles://` et `gpx://` sont enregistrés en amont par
  // /dist/map-maplibre.js (cf. frontend/src/apps/map-maplibre.ts).

  const map = new maplibregl.Map({
    container: "map",
    style: {
      version: 8,
      sources: {
        basemap: { type: "raster", tiles: [BASEMAPS[currentBasemap].url], tileSize: 256, maxzoom: BASEMAPS[currentBasemap].maxzoom, attribution: BASEMAPS[currentBasemap].attribution },
      },
      layers: [{ id: "basemap", type: "raster", source: "basemap" }],
    },
    center: [5.420, 45.391],
    zoom: 6.5,
    dragRotate: false,       // pas de rotation / pitch au clic droit (ni ctrl+drag)
    pitchWithRotate: false,
    // ?sync=true : la vue (zoom/lat/lng) est synchronisée dans le hash de l'URL (#zoom/lat/lng),
    // relue au chargement et mise à jour à chaque déplacement.
    hash: new URLSearchParams(location.search).get("sync") === "true",
  });

  // Built-in controls
  map.addControl(new maplibregl.NavigationControl({ showCompass: false }), "top-left");
  map.addControl(new maplibregl.FullscreenControl(), "top-left");
  map.addControl(new maplibregl.GeolocateControl({ positionOptions: { enableHighAccuracy: true }, trackUserLocation: true }), "top-left");
  map.addControl(new maplibregl.ScaleControl({ maxWidth: 125, unit: "metric" }), "bottom-left");

  // La carte devient opaque une fois chargée : elle masque alors le message de secours.
  map.on("load", () => {
    document.getElementById("map").classList.add("bg-base-100");
  });

  function stopAllPropagation(el) {
    ["mousedown", "dblclick", "wheel", "touchstart", "click"].forEach((ev) =>
      el.addEventListener(ev, (e) => e.stopPropagation())
    );
  }

  // ============================================================
  // Tooltip helper (remplace L.Tooltip)
  // ============================================================
  function attachTooltip(marker, html, opts = {}) {
    if (!marker) return;
    const { permanent = false, direction = "right", className = "" } = opts;
    const el = marker.getElement();
    if (!el) return;
    // Remove existing tip and listeners
    el.querySelectorAll(":scope > .vg-tip").forEach((n) => n.remove());
    if (el._vgTipListeners) {
      el.removeEventListener("mouseenter", el._vgTipListeners.enter);
      el.removeEventListener("mouseleave", el._vgTipListeners.leave);
      el._vgTipListeners = null;
    }
    el.classList.remove("vg-marker-focus");

    const tip = document.createElement("div");
    // Apply default look only when no custom className overrides the chrome
    const useDefaultLook = !className;
    tip.className = `vg-tip dir-${direction}${useDefaultLook ? " vg-tip-default" : ""}${className ? " " + className : ""}`;
    tip.innerHTML = html;
    tip.style.display = permanent ? "block" : "none";
    el.appendChild(tip);

    if (permanent) {
      el.classList.add("vg-marker-focus");
    } else {
      const enter = () => { tip.style.display = "block"; el.classList.add("vg-marker-focus"); };
      const leave = () => { tip.style.display = "none"; el.classList.remove("vg-marker-focus"); };
      el.addEventListener("mouseenter", enter);
      el.addEventListener("mouseleave", leave);
      el._vgTipListeners = { enter, leave };
    }
    marker._vgTip = tip;
  }
  function removeTooltip(marker) {
    if (!marker) return;
    const el = marker.getElement?.();
    if (!el) return;
    el.querySelectorAll(":scope > .vg-tip").forEach((n) => n.remove());
    if (el._vgTipListeners) {
      el.removeEventListener("mouseenter", el._vgTipListeners.enter);
      el.removeEventListener("mouseleave", el._vgTipListeners.leave);
      el._vgTipListeners = null;
    }
    el.classList.remove("vg-marker-focus");
  }
</script>

<script>
  // ============================================================
  // Données injectées par PHP (identique à carte.php)
  // ============================================================
  const falaisesBase = <?php echo json_encode($falaises); ?>;
  const highlightedFalaiseIds = <?= json_encode(explode(',', $highlight)) ?>;
  const accesPieton = <?php echo json_encode($accesPieton); ?>;
  const itineraires = <?php echo json_encode($itineraires); ?>.map(it => ({ ...it, tempsVelo: calculate_time(it) }));
  const arretsBase = <?php echo json_encode($arrets); ?>.map(g => {
    g.villes = (g.villes || "")
      .split("=|=")
      .map(v => {
        const [ville_id, ville, durStr, nCorresp, tgv] = v.split("|");
        return { ville_id, ville, temps: parseInt(durStr), nCorresp: parseInt(nCorresp), train_tgv: parseInt(tgv) };
      });
    return g;
  });
  const falaises = falaisesBase.map(f => {
    const access = itineraires.filter(i => i.falaise_id === f.falaise_id).map(it => {
      const arret = arretsBase.find(g => g.arret_id === it.arret_id);
      const villes = arret?.villes.map(v => {
        const tempsTrainVelo = v.temps + it.tempsVelo;
        const tempsTotal = tempsTrainVelo + (f.maa || 0);
        return { ...v, tempsTrainVelo, tempsTotal };
      }) || [];
      return { ...it, arret, villes };
    }).sort((a, b) => a.tempsVelo - b.tempsVelo);
    if (highlightedFalaiseIds.includes(f.falaise_id)) f.highlighted = true;
    // `type` calculé en amont (au lieu d'attendre renderFalaises) : sinon
    // info_update() compte 0 si le Vue info-ready arrive avant map.on('load').
    const pieton = accesPieton.filter(p => p.falaise_id === f.falaise_id).map(p => ({ arret: arretsBase.find(a => a.arret_id === p.arret_id), acces: p })).filter(p => p.arret);
    // Accès pris en compte par les filtres : itinéraires vélo + accès à pied depuis un
    // arrêt (sans temps vélo) quand cet arrêt n'a pas déjà un itinéraire vers la falaise.
    const accessFiltre = [
      ...access,
      ...pieton
        .filter(p => !access.some(it => it.arret_id === p.arret.arret_id))
        .map(p => ({
          arret: p.arret, arret_id: p.arret.arret_id, pieton: true,
          tempsVelo: 0, velo_km: 0, velo_dplus: 0, velo_dmoins: 0,
          villes: (p.arret.villes || []).map(v => ({ ...v, tempsTrainVelo: v.temps, tempsTotal: v.temps + (f.maa || 0) })),
        })),
    ];
    return { ...f, access, pieton, accessFiltre, type: access.length > 0 || pieton.length > 0 ? "falaise" : "falaise_hors_topo" };
  });
  const arrets = arretsBase.map(g => {
    const access = itineraires.filter(i => i.arret_id === g.arret_id).map(it => {
      const falaise = falaisesBase.find(f => f.falaise_id === it.falaise_id);
      return { ...it, falaise };
    }).sort((a, b) => a.tempsVelo - b.tempsVelo);
    const pieton = accesPieton.filter(p => p.arret_id === g.arret_id).map(p => falaisesBase.find(f => f.falaise_id === p.falaise_id)).filter(Boolean);
    // Accès à pied avec leur éventuelle trace GPX (piedAcces) ; `pieton` ne garde que les falaises.
    const piedAcces = accesPieton.filter(p => p.arret_id === g.arret_id);
    return { ...g, access, pieton, piedAcces, type: access.length > 0 || pieton.length > 0 ? "arret" : "arret_hors_topo" };
  });

  // ============================================================
  // Sélecteur de couches (custom IControl)
  // ============================================================
  const OVERLAYS = [
    { id: "tgv", label: "Lignes et Gares TGV", layers: ["tgv-halo", "tgv-line", "tgv-pt", "tgv-label"] },
    { id: "camping", label: "Campings", layers: ["camping"] },
    { id: "gite", label: "Gîtes", layers: ["gite"] },
    { id: "biodiv", label: "Aires de protections de la biodiversité (escalade réglementée ou interdite)", layers: ["biodiv-regulated", "biodiv-forbidden", "biodiv-label"] },
  ];
  const overlayChecked = { tgv: true, camping: false, gite: false, biodiv: false };

  function setBasemap(name) {
    if (!BASEMAPS[name]) return;
    currentBasemap = name;
    const src = map.getSource("basemap");
    if (src && src.setTiles) src.setTiles([BASEMAPS[name].url]);
  }
  function setOverlayVisibility(overlayId, visible) {
    const ov = OVERLAYS.find(o => o.id === overlayId);
    if (!ov) return;
    overlayChecked[overlayId] = visible;
    ov.layers.forEach(lid => {
      if (map.getLayer(lid)) map.setLayoutProperty(lid, "visibility", visible ? "visible" : "none");
    });
  }

  const layerSwitcher = {
    onAdd(m) {
      const div = document.createElement("div");
      div.className = "vg-layer-switcher maplibregl-ctrl maplibregl-ctrl-group";
      const det = document.createElement("details");
      const sum = document.createElement("summary");
      // Icône "stacked layers" (style Lucide / leaflet) + label, montrés ensemble une fois ouvert.
      sum.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg><span class="vg-layer-switcher-label">Couches</span>';
      sum.title = "Couches";
      det.appendChild(sum);
      const body = document.createElement("div");
      // Basemaps (radio)
      Object.keys(BASEMAPS).forEach((name) => {
        const lab = document.createElement("label");
        const r = document.createElement("input");
        r.type = "radio"; r.name = "vg-basemap"; r.value = name;
        if (name === currentBasemap) r.checked = true;
        r.addEventListener("change", () => { if (r.checked) setBasemap(name); });
        lab.appendChild(r); lab.appendChild(document.createTextNode(" " + name));
        body.appendChild(lab);
      });
      body.appendChild(document.createElement("hr"));
      // Overlays (checkbox)
      OVERLAYS.forEach((ov) => {
        const lab = document.createElement("label");
        const c = document.createElement("input");
        c.type = "checkbox"; c.checked = overlayChecked[ov.id];
        c.addEventListener("change", () => setOverlayVisibility(ov.id, c.checked));
        lab.appendChild(c); lab.appendChild(document.createTextNode(" " + ov.label));
        body.appendChild(lab);
      });
      det.appendChild(body);
      div.appendChild(det);
      stopAllPropagation(div);
      return div;
    },
    onRemove() { },
  };
  map.addControl(layerSwitcher, "top-left");

  // ============================================================
  // Mounts Vue (filtres top-right, panneau info bottom-right)
  // ============================================================
  const filtersControl = {
    onAdd() {
      const div = document.createElement("div");
      div.className = "leaflet-filters-control maplibregl-ctrl";
      div.id = "vue-map-filters";
      div.dataset.villes = <?= json_encode(json_encode($villes), JSON_HEX_APOS) ?>;
      div.dataset.falaises = <?= json_encode(json_encode(array_map(fn($f) => ["falaise_id" => $f["falaise_id"], "falaise_nom" => $f["falaise_nom"]], $falaises)), JSON_HEX_APOS) ?>;
      div.dataset.arrets = <?= json_encode(json_encode(array_map(fn($g) => ["arret_id" => $g["arret_id"], "arret_nom" => $g["arret_nom"], "types" => $g["types"]], $arrets)), JSON_HEX_APOS) ?>;
      stopAllPropagation(div);
      return div;
    },
    onRemove() { },
  };
  map.addControl(filtersControl, "top-right");

  const infoControl = {
    onAdd() {
      const div = document.createElement("div");
      div.className = "info w-[calc(100%-20px)] md:w-max md:max-w-[33.333vw] maplibregl-ctrl";
      div.id = "vue-info-panel";
      stopAllPropagation(div);
      return div;
    },
    onRemove() { },
  };
  map.addControl(infoControl, "bottom-right");

  // ============================================================
  // État global
  // ============================================================
  let selected = null;
  const itinerairesLines = []; // [{ id, marker }]

  // MapLibre n'a pas l'équivalent du `autoClose` de Leaflet : les popups
  // s'empilent. Et comme chaque handler de clic marker fait stopPropagation(),
  // l'event `click` de la map — seul déclencheur du `closeOnClick` interne —
  // n'est jamais atteint. On centralise donc l'ouverture pour n'avoir qu'un
  // popup ouvert à la fois, avec toggle sur re-clic (comme bindPopup).
  let openedPopup = null;
  function closePopup() {
    const p = openedPopup;
    openedPopup = null;
    p?.remove();
  }
  // `toggle` : re-cliquer le marker déjà ouvert referme (comportement bindPopup).
  // Depuis la recherche on force l'ouverture, sans toggle.
  function openPopup(popup, coords, toggle = false) {
    if (toggle && openedPopup === popup) { closePopup(); return; }
    closePopup();
    openedPopup = popup;
    popup.setLngLat(coords).addTo(map);
    // Fermeture via la croix ou le clic carte : on ne garde pas de ref morte.
    popup.once("close", () => { if (openedPopup === popup) openedPopup = null; });
  }

  // « Voir la ligne » (Lot 7) : tracé de la ligne BTT d'un arrêt (couleur + halo
  // blanc, sans recadrage, avec tous ses arrêts), déclenché par le panneau d'info
  // (InfoPanel.vue) ; effacé à chaque teardown. Équivalent MapLibre de
  // js/components/map/ligne-view.js.
  // Popup (nom) au clic sur un arrêt hors topo rendu en cercle MapLibre.
  function bindStopClick(layerId) {
    map.on("click", layerId, (e) => {
      const f = e.features[0];
      openPopup(
        new maplibregl.Popup({ maxWidth: "300px" }).setHTML(escapeHtml(f.properties.nom || f.properties.name || "")),
        f.geometry.coordinates
      );
      e.preventDefault?.();
    });
    map.on("mouseenter", layerId, () => { map.getCanvas().style.cursor = "pointer"; });
    map.on("mouseleave", layerId, () => { map.getCanvas().style.cursor = ""; });
  }
  let ligneLayerIds = [];
  function clearLigne() {
    ligneLayerIds.forEach((id) => {
      if (map.getLayer(id)) map.removeLayer(id);
      if (map.getSource(id)) map.removeSource(id);
    });
    ligneLayerIds = [];
  }
  function showLigne(ligne) {
    const c = (ligne.couleur || "").trim();
    const color = c && CSS.supports("color", c) ? c : "#2563eb";
    const n = Math.random().toString(36).slice(2, 7);
    const lines = ligne.geometry?.coordinates ?? [];
    const add = (id, data, type, layout, paint) => {
      map.addSource(id, { type: "geojson", data });
      map.addLayer({ id, type, source: id, layout, paint });
      ligneLayerIds.push(id);
    };
    if (lines.length) {
      const geom = { type: "Feature", geometry: { type: "MultiLineString", coordinates: lines } };
      const layout = { "line-cap": "round", "line-join": "round" };
      add(`ligne-halo-${n}`, geom, "line", layout, { "line-color": "#ffffff", "line-width": 8, "line-opacity": 0.95 });
      add(`ligne-voir-${n}`, geom, "line", layout, { "line-color": color, "line-width": 4 });
    }
    // Tous les arrêts liés à la ligne : pastilles de la couleur de la ligne
    const stops = (ligne.arrets ?? []).map((a) => ({
      type: "Feature", properties: { nom: a.nom }, geometry: { type: "Point", coordinates: [a.lng, a.lat] },
    }));
    if (stops.length) {
      const ringsId = `ligne-rings-${n}`;
      add(ringsId, { type: "FeatureCollection", features: stops }, "circle", {}, {
        "circle-radius": 5, "circle-color": color, "circle-stroke-color": "#ffffff", "circle-stroke-width": 2,
      });
      bindStopClick(ringsId);
    }
  }
  window.addEventListener("velogrimpe:voir-ligne", (e) => {
    clearLigne();
    (e.detail?.lignes ?? []).forEach(showLigne);
  });

  function teardown() {
    clearLigne();
    window.dispatchEvent(new CustomEvent("velogrimpe:voir-ligne", { detail: null }));
    closePopup();
    if (selected !== null && selected.type === "falaise" && selected.filteredOut) {
      // hide previously-shown filtered-out selected falaise
      selected.marker?.remove();
      selected.marker = null;
      selected.displayMode = "hidden";
    }
    selected = null;
    itinerairesLines.forEach(({ id, marker }) => {
      if (map.getLayer(id)) map.removeLayer(id);
      if (map.getSource(id)) map.removeSource(id);
      marker?.remove();
    });
    itinerairesLines.length = 0;
    arrets.forEach((arret) => {
      if (arret.type === "arret" && arret.marker) {
        attachTooltip(arret.marker, escapeHtml(arret.arret_nom), { direction: "right" });
      }
    });
    falaises.forEach((falaise) => {
      if (falaise.type === "falaise" && falaise.marker) {
        attachTooltip(falaise.marker, escapeHtml(falaise.falaise_nom), { direction: "right" });
      }
    });
  }

  // ============================================================
  // GPX -> GeoJSON via maplibre-gl-vector-text-protocol
  // ============================================================
  function extractCoords(geojson) {
    if (!geojson) return [];
    const feats = geojson.type === "FeatureCollection" ? geojson.features : [geojson];
    for (const f of feats) {
      const g = f.geometry;
      if (!g) continue;
      if (g.type === "LineString") return g.coordinates;
      if (g.type === "MultiLineString") return g.coordinates.flat();
    }
    return [];
  }

  // opts : lineColor (couleur CSS du trait, défaut `color`), tipClass (classe vg-color-*, défaut `color`),
  // tipText (texte du tooltip ; null = pas de tooltip ; défaut = temps vélo estimé).
  async function renderGpx(it, color, opts = {}) {
    const id = `gpx-${it.velo_id}-${Math.random().toString(36).slice(2, 7)}`;
    if (map.getSource(id)) { try { map.removeLayer(id); map.removeSource(id); } catch (e) { } }
    map.addSource(id, { type: "geojson", data: "gpx:///public/gpx/" + gpx_path(it) });
    map.addLayer({
      id, type: "line", source: id,
      layout: { "line-cap": "round", "line-join": "round" },
      paint: { "line-color": opts.lineColor || color, "line-width": 5 },
    });
    map.on("mouseenter", id, () => { map.getCanvas().style.cursor = "pointer"; map.setPaintProperty(id, "line-width", 10); try { map.moveLayer(id); } catch (e) { } });
    map.on("mouseleave", id, () => { map.getCanvas().style.cursor = ""; map.setPaintProperty(id, "line-width", 5); });
    map.on("click", id, (e) => { e.preventDefault?.(); });

    // Récup des coordonnées parsées par le plugin pour positionner le tooltip
    let coords = [];
    try {
      const src = map.getSource(id);
      const data = await src.getData();
      coords = extractCoords(data);
    } catch (err) {
      console.warn("GPX load failed", id, err);
    }
    // Track id without marker so teardown can clean up even if tooltip is skipped
    const entry = { id, marker: null };
    itinerairesLines.push(entry);
    const tipText = opts.tipText !== undefined ? opts.tipText : format_time(calculate_time(it));
    if (!coords.length || tipText === null) return entry;

    const mid = coords[Math.floor(coords.length / 2)];
    const tipEl = document.createElement("div");
    tipEl.className = `vg-velo-tooltip vg-color-${opts.tipClass || color}`;
    tipEl.style.pointerEvents = "none";
    tipEl.innerHTML = tipText;
    entry.marker = new maplibregl.Marker({ element: tipEl }).setLngLat(mid).addTo(map);
    return entry;
  }

  // ============================================================
  // Marqueurs falaises (DOM markers)
  // ============================================================
  function buildFalaiseEl(falaise, size) {
    const el = document.createElement("div");
    el.className = "vg-marker vg-falaise-el";
    el.style.width = size + "px";
    el.style.height = size + "px";
    const img = document.createElement("img");
    img.src = falaiseIconUrl(falaise.falaise_fermee, falaise.falaise_bloc);
    img.width = size; img.height = size;
    img.alt = "";
    el.appendChild(img);
    return el;
  }
  function buildHighlightEl(name) {
    const el = document.createElement("div");
    el.className = "vg-label";
    el.innerHTML = `<div class="absolute z-1000 top-0 left-1/2 w-fit text-nowrap -translate-x-1/2 bg-linear-to-r from-primary to-secondary border-2 border-white text-white text-xs p-[2px] leading-none rounded-md">${escapeHtml(name)}</div>`;
    el.style.width = "0";
    el.style.height = "0";
    return el;
  }

  function setFalaiseMarker(falaise, mode) {
    const initMarker = () => {
      const el = buildFalaiseEl(falaise, defaultMarkerSize);
      el.title = "Clic pour voir les accès, puis second clic pour accéder à la fiche complète";
      const marker = new maplibregl.Marker({ element: el, anchor: "bottom" })
        .setLngLat(lngLat(falaise.falaise_latlng))
        .addTo(map);
      falaise.marker = marker;

      // Nom : couches MapLibre « falaises-labels-* » (sauf falaises mises en avant, nommées par hmarker)
      if (falaise.highlighted) {
        const hmarker = new maplibregl.Marker({ element: buildHighlightEl(falaise.falaise_nom), anchor: "bottom" })
          .setLngLat(lngLat(falaise.falaise_latlng))
          .addTo(map);
        falaise.hmarker = hmarker;
      }
      attachTooltip(marker, escapeHtml(falaise.falaise_nom), { direction: "right" });

      el.addEventListener("click", (ev) => {
        ev.stopPropagation();
        closePopup();
        if (selected === null || selected.falaise_id !== falaise.falaise_id) {
          teardown();
          selected = falaise;
          info_update();
          const pts = [lngLat(falaise.falaise_latlng), ...falaise.access.map(it => lngLat(it.arret.arret_latlng)), ...falaise.pieton.map(p => lngLat(p.arret.arret_latlng))];
          map.fitBounds(bboxOf(pts), { padding: { top: 50, right: 100, bottom: 200, left: 40 }, duration: 500, maxZoom: 14 });

          setTimeout(() => {
            // Une arret peut être l'origine de plusieurs itinéraires vers cette
            // falaise (variantes vélo). On ne tagge le tooltip qu'au 1er passage
            // (= itinéraire le plus court car access est trié par tempsVelo),
            // sinon la couleur du dernier itinéraire écrase les précédentes.
            const tagged = new Set();
            falaise.access.forEach((it, i) => {
              const c = itinerairesColors[i % itinerairesColors.length];
              renderGpx(it, c);
              if (tagged.has(it.arret.arret_id)) return;
              tagged.add(it.arret.arret_id);
              const station = arrets.find(g => g.arret_id === it.arret.arret_id);
              if (station && station.marker) {
                attachTooltip(station.marker, escapeHtml(station.arret_nom), {
                  direction: "right", permanent: true,
                  className: `vg-station-tooltip vg-color-${c}`,
                });
              }
            });
            falaise.pieton.forEach(({ arret, acces }) => {
              if (acces.has_gpx) renderGpx(acces, "pieton", piedGpxOpts(acces));
              const station = arrets.find(a => a.arret_id === arret.arret_id);
              if (station && station.marker) {
                attachTooltip(station.marker, escapeHtml(station.arret_nom), {
                  direction: "right", permanent: true, className: "vg-station-tooltip vg-color-pieton",
                });
              }
            });
          }, 760);
        } else {
          window.location.href = `/falaise.php?falaise_id=${falaise.falaise_id}`;
        }
      });
    };

    if (falaise.displayMode === mode) return;
    if (!falaise.marker || falaise.displayMode === "hidden") {
      initMarker();
    }
    falaise.displayMode = mode;

    const applyIconSize = (size) => {
      const img = falaise.marker.getElement().querySelector("img");
      if (img) { img.width = size; img.height = size; }
      falaise.marker.getElement().style.width = size + "px";
      falaise.marker.getElement().style.height = size + "px";
    };

    switch (mode) {
      case "normal":
      case "normal+label":
        falaise.marker.getElement().style.opacity = 1;
        applyIconSize(defaultMarkerSize);
        return;
      case "reduced":
        falaise.marker.getElement().style.opacity = 1;
        applyIconSize(20);
        return;
      case "faded":
        falaise.marker.getElement().style.opacity = 0.5;
        applyIconSize(24);
        return;
      case "hidden":
        falaise.marker.remove();
        // Garder les refs pour ré-init si besoin
        return;
    }
  }

  function setFalaiseHTMarker(falaise, mode) {
    if (falaise.displayMode === mode) return;
    if (falaise.displayMode !== undefined && falaise.marker) {
      falaise.marker.remove();
    }
    falaise.displayMode = mode;
    const size = 20;
    const init = () => {
      const el = buildFalaiseEl(falaise, size);
      el.style.opacity = 0.7; // icône des falaises hors topo : 70 %
      const marker = new maplibregl.Marker({ element: el, anchor: "bottom" })
        .setLngLat(lngLat(falaise.falaise_latlng))
        .addTo(map);
      falaise.marker = marker;

      const popupHtml = `<div class="flex flex-col gap-1">`
        + `<div class="text-slate-400"><span class="uppercase">hors topo</span> (aucun accès décrit)</div>`
        + `<div class="text-sm font-bold">${escapeHtml(falaise.falaise_nom)}</div>`
        + (falaise.falaise_fermee ? `<div class="text-error">${escapeHtml(falaise.falaise_fermee).replace(/\n/g, "<br>")}</div>` : "")
        + `<div class="flex gap-2 w-full justify-end">`
        + `  <a href="/ajout/ajout_falaise.php?falaise_id=${falaise.falaise_id}" class="btn btn-xs btn-primary">Renseigner la falaise</a>`
        + `  <a href="/ajout/ajout_velo.php?falaise_id=${falaise.falaise_id}" class="btn btn-xs btn-primary">Ajouter accès</a>`
        + `</div></div>`;
      // focusAfterOpen: MapLibre focus le 1er élément focusable du contenu (ici le
      // bouton "Renseigner la falaise"), ce qui affiche un focus ring daisyUI que
      // Leaflet n'a pas — on le désactive pour rester iso avec carte.php.
      falaise._popup = new maplibregl.Popup({ offset: 20, closeButton: true, maxWidth: "300px", focusAfterOpen: false });
      falaise._popup.setHTML(popupHtml);
      el.addEventListener("click", (ev) => {
        ev.stopPropagation();
        openPopup(falaise._popup, lngLat(falaise.falaise_latlng), true);
      });
    };
    if (!falaise.marker) init();
    switch (mode) {
      case "normal":
      case "normal+label":
        falaise.marker.addTo(map);
        return;
      case "hidden":
        falaise.marker?.remove();
        return;
    }
  }

  // ============================================================
  // Marqueurs arrets
  // ============================================================
  // Module d'icône des arrêts (ES module partagé avec Leaflet) : chargé en
  // asynchrone, le premier rendu attend sa disponibilité (cf. map.on("load")).
  let arretIconMod = null;
  let arretGroupesMod = null;
  function buildArretEl(types, size) {
    const el = document.createElement("div");
    const { html, size: effectiveSize } = arretIconMod.arretIconHtml(types, size);
    el.className = "vg-marker vg-arret-icon";
    el.style.width = effectiveSize + "px";
    el.style.height = effectiveSize + "px";
    el.innerHTML = html;
    return el;
  }
  // Sélection d'un arrêt du topo (clic sur son marqueur DOM ou sur son point MapLibre) : itinéraires vers ses falaises.
  function selectArret(arret) {
    teardown();
    selected = arret;
    info_update();
    // Pas de recadrage au clic sur un arrêt : le zoom et le centre restent ceux de l'utilisateur

    setTimeout(() => {
      // Idem côté arret : plusieurs itinéraires peuvent desservir la même
      // falaise — on ne tagge le tooltip falaise qu'au 1er passage.
      const tagged = new Set();
      arret.access.forEach((it, i) => {
        const c = itinerairesColors[i % itinerairesColors.length];
        if (falaises.find(f => f.falaise_id === it.falaise.falaise_id)?.filteredOut) return;
        renderGpx(it, c);
        if (tagged.has(it.falaise.falaise_id)) return;
        tagged.add(it.falaise.falaise_id);
        const falaise = falaises.find(f => f.falaise_id === it.falaise.falaise_id);
        if (falaise && falaise.marker) {
          attachTooltip(falaise.marker, escapeHtml(falaise.falaise_nom), {
            direction: "right", permanent: true,
            className: `vg-station-tooltip vg-color-${c}`,
          });
        }
      });
      // Accès à pied qui ont une trace GPX (sans trace : rien n'est dessiné)
      arret.piedAcces.forEach((acces) => {
        if (!acces.has_gpx) return;
        if (falaises.find(f => f.falaise_id === acces.falaise_id)?.filteredOut) return;
        renderGpx(acces, "pieton", piedGpxOpts(acces));
      });
    }, 760);
  }

  function setArretMarker(arret, mode) {
    if (arret.displayMode === mode) return;
    if (arret.marker) arret.marker.remove();
    const el = buildArretEl(arret.types, 24);
    const marker = new maplibregl.Marker({ element: el, anchor: "center" })
      .setLngLat(lngLat(arret.arret_latlng))
      .addTo(map);
    arret.marker = marker;
    arret.displayMode = mode;
    attachTooltip(marker, escapeHtml(arret.arret_nom), { direction: "right" });

    el.addEventListener("click", (ev) => {
      ev.stopPropagation();
      selectArret(arret);
      attachTooltip(marker, escapeHtml(arret.arret_nom), { direction: "top", permanent: true });
    });

    if (mode === "hidden") {
      arret.marker.remove();
    }
  }

  // ============================================================
  // Rendus zoom-adaptifs
  // ============================================================
  function renderFalaises() {
    const zoom = map.getZoom();
    falaises.forEach((falaise) => {
      if (!falaise.falaise_latlng) return;
      // Du topo dès qu'un accès est décrit, vélo ou à pied.
      if (falaise.access.length === 0 && falaise.pieton.length === 0) {
        falaise.type = "falaise_hors_topo";
        if (zoom < 11 || falaise.filteredOut) {
          setFalaiseHTMarker(falaise, "hidden");
        } else if (zoom < 14) {
          setFalaiseHTMarker(falaise, "normal");
        } else {
          setFalaiseHTMarker(falaise, "normal+label");
        }
      } else {
        falaise.type = "falaise";
        if (falaise.filteredOut) {
          if (falaise === selected) setFalaiseMarker(falaise, "faded");
          else setFalaiseMarker(falaise, "hidden");
          return;
        }
        if (falaise.falaise_fermee) {
          if (zoom < 11) setFalaiseMarker(falaise, "hidden");
          else if (zoom < 12) setFalaiseMarker(falaise, "normal");
          else setFalaiseMarker(falaise, "normal+label");
        } else {
          if (zoom < 9) setFalaiseMarker(falaise, "reduced");
          else if (zoom < 12) setFalaiseMarker(falaise, "normal");
          else setFalaiseMarker(falaise, "normal+label");
        }
      }
    });
    updateFalaiseLabels();
  }
  // Noms de falaises (couches MapLibre, collisions gérées) : topo ouvertes dès z8, topo fermées dès z11, hors topo dès z11.
  // Faible densité tant que « fullZoom » n'est pas atteint (z12 / z12 / z14 = anciens seuils des labels DOM) ; à partir
  // de là tous les noms sont affichés (chevauchements autorisés, comme les anciens labels DOM). Taille 10 px à z8
  // → 14 px (taille d'origine) à z12.
  const FALAISE_LABEL_LAYERS = [
    { id: "falaises-labels-topo", kind: "topo", minzoom: 8, fullZoom: 12 },
    { id: "falaises-labels-fermee", kind: "fermee", minzoom: 11, fullZoom: 12 },
    { id: "falaises-labels-ht", kind: "ht", minzoom: 11, fullZoom: 14 },
  ];
  let falaiseLabelsSig = "";
  function addFalaiseLabelLayers() {
    map.addSource("falaises-labels", { type: "geojson", data: { type: "FeatureCollection", features: [] } });
    FALAISE_LABEL_LAYERS.forEach(({ id, kind, minzoom, fullZoom }) => map.addLayer({
      id, type: "symbol", source: "falaises-labels", minzoom,
      filter: ["==", ["get", "kind"], kind],
      layout: {
        "text-field": ["get", "nom"], "text-size": ["interpolate", ["linear"], ["zoom"], 8, 10, 12, 14],
        "text-max-width": 10, "text-anchor": "top",
        "text-allow-overlap": ["step", ["zoom"], false, fullZoom, true],
        "text-ignore-placement": ["step", ["zoom"], false, fullZoom, true],
        "text-padding": ["interpolate", ["linear"], ["zoom"], 8, 30, 12, 8], // très clairsemé à z8, plus dense ensuite
        "text-font": ["Open Sans Bold", "Arial Unicode MS Bold"],
      },
      paint: { "text-color": "#2e8b57", "text-halo-color": "#fff", "text-halo-width": ["interpolate", ["linear"], ["zoom"], 8, 0.8, 12, 1.5], "text-opacity": kind === "ht" ? 0.75 : 1 },
    }));
  }
  function updateFalaiseLabels() {
    if (!map.getSource("falaises-labels")) return;
    const features = [];
    falaises.forEach((f) => {
      if (!f.falaise_latlng || f.filteredOut || f.highlighted) return;
      const ht = f.access.length === 0 && f.pieton.length === 0;
      const kind = ht ? "ht" : f.falaise_fermee ? "fermee" : "topo";
      features.push({ type: "Feature", properties: { nom: f.falaise_nom, kind, id: f.falaise_id }, geometry: { type: "Point", coordinates: lngLat(f.falaise_latlng) } });
    });
    const sig = features.map(f => f.properties.kind + f.properties.id).join();
    if (sig === falaiseLabelsSig) return;
    falaiseLabelsSig = sig;
    map.getSource("falaises-labels").setData({ type: "FeatureCollection", features });
  }
  // Points des arrêts du topo : couches cercle MapLibre, minuscules avec mini halo au premier zoom, taille pleine (12 px de
  // diamètre, bord 2 px) au dernier, où l'icône DOM prend le relais. Gares TER/TGV z6 → z8, autres modalités (bus, tram,
  // téléphérique) z8 → z10. Clic = sélection de l'arrêt, survol = nom.
  const ARRET_DOT_LAYERS = [
    { id: "arrets-gares-dots", gare: true, z0: 6, z1: 8 },
    { id: "arrets-bus-dots", gare: false, z0: 8, z1: 10 },
  ];
  let arretDotsPrets = false;
  function addArretDotLayers() {
    map.addSource("arrets-dots", { type: "geojson", data: { type: "FeatureCollection", features: [] } });
    ARRET_DOT_LAYERS.forEach(({ id, gare, z0, z1 }) => map.addLayer({
      id, type: "circle", source: "arrets-dots", minzoom: z0, maxzoom: z1,
      filter: ["==", ["get", "gare"], gare],
      paint: {
        "circle-radius": ["interpolate", ["linear"], ["zoom"], z0, 1.5, z1, 4],
        "circle-color": ["get", "color"],
        "circle-stroke-color": "#ffffff",
        "circle-stroke-width": ["interpolate", ["linear"], ["zoom"], z0, 0.5, z1, 2],
      },
    }));
    const ids = ARRET_DOT_LAYERS.map(l => l.id);
    const idOf = (e) => arrets.find(a => a.arret_id === e.features[0].properties.id);
    const popup = (extra) => new maplibregl.Popup({ className: "vg-gare-popup", anchor: "bottom", offset: 10, maxWidth: "none", closeButton: false, ...extra });
    map.on("click", ids, (e) => {
      const arret = idOf(e);
      if (!arret) return;
      selectArret(arret);
      openPopup(popup().setHTML(escapeHtml(arret.arret_nom)), lngLat(arret.arret_latlng));
      e.preventDefault?.();
    });
    const hover = popup({ closeOnClick: false });
    map.on("mousemove", ids, (e) => {
      map.getCanvas().style.cursor = "pointer";
      const arret = idOf(e);
      if (arret && openedPopup === null) hover.setLngLat(lngLat(arret.arret_latlng)).setHTML(escapeHtml(arret.arret_nom)).addTo(map);
    });
    map.on("mouseleave", ids, () => { map.getCanvas().style.cursor = ""; hover.remove(); });
  }
  // Alimente la source une fois les types d'arrêts calculés (premier renderArrets).
  function ensureArretDots() {
    if (arretDotsPrets || !map.getSource("arrets-dots")) return;
    arretDotsPrets = true;
    const features = arrets
      .filter(a => a.type === "arret" && a.arret_latlng)
      .map(a => ({
        type: "Feature",
        properties: { id: a.arret_id, gare: arretIconMod.arretEstGare(a.types), color: arretIconMod.arretIconColor(arretIconMod.arretTypeDominant(a.types)) },
        geometry: { type: "Point", coordinates: lngLat(a.arret_latlng) },
      }));
    map.getSource("arrets-dots").setData({ type: "FeatureCollection", features });
  }
  function renderArrets() {
    if (!arretIconMod) return;
    const zoom = map.getZoom();
    arrets.forEach((arret) => {
      if (!arret.arret_latlng) return;
      if (arret.access.length === 0 && arret.pieton.length === 0) {
        arret.type = "arret_hors_topo";
        // Gares : layer PMTiles "gares-pm-circle/-label" (zoom 10+/11+).
        // Autres modalités : point DOM, même seuil que le cercle PMTiles.
        // Bus/tram/téléphérique hors topo : jamais affichés.
        return;
      }
      arret.type = "arret";
      // Icône DOM dès z8 (gares) / z10 (bus, tram, téléphérique) ; avant : points MapLibre (cf. ARRET_DOT_LAYERS).
      const mode = zoom < (arretIconMod.arretEstGare(arret.types) ? 8 : 10) ? "hidden" : "normal";
      setArretMarker(arret, mode);
    });
    ensureArretDots();
  }

  // Click sur la carte = teardown
  map.on("click", (e) => {
    // Ignore si on a cliqué sur un layer GPX (déjà géré)
    if (e.defaultPrevented) return;
    if (selected) {
      teardown();
      info_update();
    }
  });

  map.on("zoomend", () => { renderFalaises(); renderArrets(); });
  map.on("moveend", () => { renderArrets(); });

  // ============================================================
  // Panneau info Vue
  // ============================================================
  function info_update() {
    const nFalaises = falaises.filter(f => f.type === "falaise").length;
    const nFalaiseFiltered = falaises.filter(f => f.type === "falaise" && !f.filteredOut).length;
    if (window.velogrimpe?.carteInfo) {
      window.velogrimpe.carteInfo.updateStats(nFalaises, nFalaiseFiltered);
      window.velogrimpe.carteInfo.setSelected(selected);
    }
    setTimeout(() => {
      if (window.innerWidth >= 768) {
        document.querySelectorAll("#vue-info-panel details").forEach((d) => d.open = true);
      }
    }, 50);
  }
</script>

<script>
  // ============================================================
  // Overlays PMTiles (au map.load)
  // ============================================================
  // SVG icônes campings & gîtes (extraits de load-vector-tiles.js, allégés)
  const CAMPING_SVG = `<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 393 395">
<path d="M183 354 c0 -1 -0.5 -1.3 -2 -2.5 -4 -0.2 -2 -0.8 -68 -0.8 -78 0 -70.4 7 -71.7 -19.7 -0.8 -17.3 -15.8 -12.8 140 -12.8 127.2 0 152.2 -0.6 152.9 1.1 6.2 5.3 8 25.8 3.2 30.4 -0.6 1.6 -23.8 1 -73.4 1.3 l -54.3 0.3 -1.2 0.8 c -1.6 1.2 -0.5 0.1 -0.5 0.9 0 1.3 -5.3 1 -13.2 1z M191 96 c1.2 1.3 130.5 220.8 129.7 221 -5.8 1.3 -48 -0.5 -56 -1.1 l -36.9 -64.6 c -8.2 -8.3 -26.4 -49.4 -32.4 -52.7 -1 0.6 -13.6 20.9 -31.8 52.5 L 127 316 64 314.7 C 79.7 278.5 190.4 94.7 191 96z M163 54 c-1 -2.7 2.5 -6.8 5.2 -7.8 4.6 -1.8 8.8 -1.1 14.4 11.8 l 11.5 20 c 0 0 -7.6 16.7 -9.2 14z" fill="#228b22"/>
<path d="M196 198 l -70.6 119 142.3 0.7z" fill="#fff" stroke="#000" stroke-width="7"/>
<path d="M61 316 c0 0 118.7 -208.4 151.5 -265.2 5.9 -10.3 22.6 -1.9 16.2 9.5 L 208 97 334 317" fill="none" stroke="#000" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/>
<path d="M183 353 H 45 c -5.6 0 -9 -36.5 1.4 -36.5 40.6 0 228.5 1.1 300.5 1.1 4.9 0 8.8 35.6 -0.3 35.8 -21.5 0.4 -138.1 0.6 -138.1 0.6" fill="none" stroke="#000" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/>
<path d="M184 96.5 c0 0 -8.2 -13.7 -21.7 -37.1 -7.8 -13.4 8.5 -23.4 16.7 -9.2 11.1 19.3 16.6 27.7 16.6 27.7" fill="none" stroke="#000" stroke-width="7" stroke-linecap="round"/>
</svg>`;
  const GITE_SVG = `<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 656 622">
<g transform="translate(76,55)">
<path d="M91 499 c-7 -1 -12 -4 -17 -10 -8 -9 -8 -7 -8 -71 0 -34 0.4 -57 1 -58 0.5 -1 2.3 -2.4 4 -3 V 356 c 0 -8.4 -0.2 -9.4 -1.8 -9.4 -1 0 -2.8 -1 -4 -2.3 C 66 332 66 331 66 313 v -19 l -9 10 c -8 8 -10 10 -14 11 -9 2 -13 0 -27 -13 C 3 288 0 283 0 276 c 0 -3 0.7 -7 1.5 -8 0.8 -1.6 54 -57.9 119 -125 130.4 -136 122.3 -128 135.6 -128 13.3 0 5.1 -7.7 135.6 128 64.6 67.3 118.1 123.6 119 125 0.8 1.6 1.5 5.3 1.5 8.2 0 7.1 -2.9 11.4 -16 24.4 -13.6 13.3 -17.9 15.4 -26.6 13.3 -4.1 -1 -6 -2.5 -14 -10.8 l -9.2 -9.6 -0 91 c 0 102 0.5 95.9 -8 105 -6.4 7 -12.2 9.5 -24.2 10.2 -10.7 0.7 -14.1 -0.3 -16.5 -4.6 -1.7 -3 -1.8 -3 -10.7 -3 -9 0 -9 0 -10.7 3 -0.9 1.6 -2.9 3.4 -4.3 4 -3.1 1.2 -273.5 1.2 -280.5 -0z" fill="#228b22"/>
<path d="M191 484 l 0.4 -48 c 0.4 -53.5 -0.1 -51.4 7.5 -66.9 3.3 -6.8 4.9 -9.7 11.8 -16.6 13.8 -13.8 25.9 -18.5 45.4 -18.6 19.4 0 31.1 4.6 45.2 18.6 6.9 6.8 8.9 8.3 12.3 15.2 7.6 15.5 7.5 14.7 7.9 68.3 l 0.4 47.7 s -77 9.3 -93 9.3 c -32.4 -6.5 -38 -9.2 -38 -9.2z" fill="#fff"/>
<path d="M88 498 C 79 495 73 489 68 479 c -1.7 -3.7 -1.5 -8.3 -1.5 -61.3 V 360 l 2.4 -1.9 c 3.2 -2.6 6.7 -2.4 9.7 0.5 L 81 362 v 55 c 0 52.8 0.1 55.2 2 59 1.1 2.1 3.5 4.8 5.4 6 3.3 2 4.4 2.1 51.6 2.1 H 188 v -46.8 c 0 -43.3 0.2 -47.4 2 -54.5 7.8 -30.5 34.9 -51.6 66 -51.6 31.1 0 58.3 21.2 66 51.6 1.8 7.1 2 11.2 2 54.5 v 46.8 h 23.4 c 22.1 0 23.5 0.1 26 2.1 3.6 2.9 3.6 8 0 10.9 -2.6 2.1 -2.6 2.1 -142.3 2 C 122 499 91 498 88 498z M 309 437 c 0 -39.9 -0.2 -47.6 -1.6 -52.2 -5.4 -18.5 -20.5 -33.2 -38.5 -37.4 -28.3 -6.7 -56.1 9.5 -64.3 37.4 -1.4 4.7 -1.6 12.3 -1.6 52.2 v 46.8 h 53 53 z" fill="#000"/>
</g>
</svg>`;

  async function loadIcon(name, svg) {
    return new Promise((resolve) => {
      const img = new Image(40, 40);
      img.onload = () => {
        try {
          // pixelRatio: 2 → l'image source 40x40 est traitée comme du 2x,
          // soit 20x20 pixels logiques à l'écran (équivalent du devicePixelRatio:2
          // utilisé par protomaps-leaflet dans l'original).
          if (!map.hasImage(name)) map.addImage(name, img, { pixelRatio: 2 });
        } catch (e) { }
        resolve();
      };
      img.onerror = () => { console.warn("Icon load failed", name); resolve(); };
      img.src = "data:image/svg+xml;charset=utf-8," + encodeURIComponent(svg);
    });
  }

  function addOverlays() {
    // --- TER lines ---
    map.addSource("trainlines", { type: "vector", url: "pmtiles:///public/trains/ter.pmtiles" });
    // Largeurs : mêmes règles que les lignes de bus (lignes-all), +1 px (z8 → z14 : 2→4 px, halo 3→7 px). Halo blanc dès z8.
    const TRAIN_WIDTH = ["interpolate", ["linear"], ["zoom"], 6, 0.5, 8, 2, 14, 4];
    const TRAIN_HALO_WIDTH = ["interpolate", ["linear"], ["zoom"], 8, 3, 14, 7];
    map.addLayer({
      id: "trainlines-halo", type: "line", source: "trainlines", "source-layer": "ter", minzoom: 8,
      layout: { "line-cap": "round", "line-join": "round" },
      paint: { "line-color": "#ffffff", "line-width": TRAIN_HALO_WIDTH, "line-opacity": 0.9 },
    });
    map.addLayer({
      id: "trainlines", type: "line", source: "trainlines", "source-layer": "ter",
      paint: { "line-color": "#000", "line-width": TRAIN_WIDTH },
    });

    // --- TGV (line + circle + label) ---
    map.addSource("tgv", { type: "vector", url: "pmtiles:///public/trains/tgv.pmtiles" });
    map.addLayer({
      id: "tgv-halo", type: "line", source: "tgv", "source-layer": "tgv", minzoom: 8,
      filter: ["==", ["geometry-type"], "LineString"],
      layout: { "line-cap": "round", "line-join": "round" },
      paint: { "line-color": "#ffffff", "line-width": TRAIN_HALO_WIDTH, "line-opacity": 0.9 },
    });
    map.addLayer({
      id: "tgv-line", type: "line", source: "tgv", "source-layer": "tgv",
      filter: ["==", ["geometry-type"], "LineString"],
      paint: { "line-color": "#c00", "line-width": TRAIN_WIDTH },
    });
    map.addLayer({
      id: "tgv-pt", type: "circle", source: "tgv", "source-layer": "tgv",
      filter: ["==", ["geometry-type"], "Point"],
      paint: {
        "circle-radius": 3,
        "circle-color": "#c00",
        "circle-stroke-color": "#fff",
        "circle-stroke-width": 1,
      },
    });
    map.addLayer({
      id: "tgv-label", type: "symbol", source: "tgv", "source-layer": "tgv", minzoom: 14,
      filter: ["==", ["geometry-type"], "Point"],
      layout: {
        "text-field": ["get", "name"],
        "text-size": 14, "text-anchor": "top", "text-offset": [0, 0.6],
        "text-font": ["Open Sans Bold", "Arial Unicode MS Bold"],
      },
      paint: { "text-color": "#c00", "text-halo-color": "#fff", "text-halo-width": 2 },
    });
    // Apply visibility per current state
    OVERLAYS.find(o => o.id === "tgv").layers.forEach(lid => map.setLayoutProperty(lid, "visibility", overlayChecked.tgv ? "visible" : "none"));

    // --- Campings + Gîtes (même PMTiles, filtre category) ---
    map.addSource("camping_src", { type: "vector", url: "pmtiles:///public/datatourisme/camping_2.pmtiles" });
    map.addLayer({
      id: "camping", type: "symbol", source: "camping_src", "source-layer": "camping", minzoom: 12,
      filter: ["==", ["get", "category"], "Camping"],
      layout: {
        "icon-image": "camping", "icon-size": 1, "icon-allow-overlap": true,
        "text-field": ["get", "name"], "text-size": 14, "text-offset": [0, 1.8], "text-anchor": "top",
        "text-font": ["Open Sans Bold", "Arial Unicode MS Bold"],
        "visibility": overlayChecked.camping ? "visible" : "none",
      },
      paint: {
        "text-color": "forestgreen", "text-halo-color": "#fff", "text-halo-width": 2,
        "text-opacity": ["step", ["zoom"], 0, 14, 1],
      },
    });
    map.addLayer({
      id: "gite", type: "symbol", source: "camping_src", "source-layer": "camping", minzoom: 12,
      filter: ["==", ["get", "category"], "Gite"],
      layout: {
        "icon-image": "gite", "icon-size": 1, "icon-allow-overlap": true,
        "text-field": ["get", "name"], "text-size": 14, "text-offset": [0, 1.8], "text-anchor": "top",
        "text-font": ["Open Sans Bold", "Arial Unicode MS Bold"],
        "visibility": overlayChecked.gite ? "visible" : "none",
      },
      paint: {
        "text-color": "forestgreen", "text-halo-color": "#fff", "text-halo-width": 2,
        "text-opacity": ["step", ["zoom"], 0, 14, 1],
      },
    });

    // --- Biodiv ---
    // Note: practices/rules sont stockés en JSON-string dans le tile. Filtres approximatifs par substring.
    map.addSource("biodiv", { type: "vector", url: "pmtiles:///public/biodiv/biodiv.pmtiles" });
    map.addLayer({
      id: "biodiv-regulated", type: "fill", source: "biodiv", "source-layer": "biodiv",
      filter: ["all",
        ["==", ["geometry-type"], "Polygon"],
        ["!", ["in", "CLIMBING-FORBIDDEN", ["coalesce", ["get", "rules"], ""]]],
      ],
      paint: { "fill-color": "tomato", "fill-opacity": 0.6 },
      layout: { "visibility": overlayChecked.biodiv ? "visible" : "none" },
    });
    map.addLayer({
      id: "biodiv-forbidden", type: "fill", source: "biodiv", "source-layer": "biodiv",
      filter: ["all",
        ["==", ["geometry-type"], "Polygon"],
        ["in", "CLIMBING-FORBIDDEN", ["coalesce", ["get", "rules"], ""]],
      ],
      paint: { "fill-color": "darkred", "fill-opacity": 0.7 },
      layout: { "visibility": overlayChecked.biodiv ? "visible" : "none" },
    });
    map.addLayer({
      id: "biodiv-label", type: "symbol", source: "biodiv", "source-layer": "biodiv", minzoom: 14,
      layout: {
        "text-field": ["get", "name"],
        "text-size": 14,
        "text-font": ["Open Sans Bold", "Arial Unicode MS Bold"],
        "visibility": overlayChecked.biodiv ? "visible" : "none",
      },
      paint: { "text-color": "tomato", "text-halo-color": "#fff", "text-halo-width": 2 },
    });

    // --- Gares hors topo depuis PMTiles (même source que falaise.php).
    // Filtre : on exclut les noms des arrets "topo" (déjà rendues comme DOM
    // markers cliquables avec icône train). Ne reste que le complément.
    // Arrêts non reliés au topo (parents / orphelins uniquement) : dès z12. Lignes de bus : dès z8, sans arrêts.
    const STOPS_MIN_ZOOM = 12;
    const topoGareNames = arrets
      .filter(g => g.type === "arret" && g.arret_nom)
      .map(g => g.arret_nom);
    const horsTopoFilter = ["!", ["in", ["get", "name"], ["literal", topoGareNames]]];

    map.addSource("arrets-pm", { type: "vector", url: "pmtiles:///public/trains/gares.pmtiles" });
    // Cercle dès zoom 10 (Leaflet montre la même chose à zoom 11, mais à
    // visuel égal MapLibre est ~1 niveau plus bas — voir comparaison
    // d'icônes falaises entre les deux captures). Label à zoom 11.
    map.addLayer({
      id: "arrets-pm-circle", type: "circle", source: "arrets-pm", "source-layer": "gares", minzoom: 9,
      filter: horsTopoFilter,
      paint: {
        // Gares hors topo : petits dès z9, taille d'origine (rayon 4, bord 1) à z12. Noms toujours dès z12.
        "circle-radius": ["interpolate", ["linear"], ["zoom"], 9, 2, 12, 4],
        "circle-color": "#000",
        "circle-stroke-color": "#fff",
        "circle-stroke-width": ["interpolate", ["linear"], ["zoom"], 9, 0.3, 12, 1],
      },
    });
    map.addLayer({
      id: "arrets-pm-label", type: "symbol", source: "arrets-pm", "source-layer": "gares", minzoom: STOPS_MIN_ZOOM,
      filter: horsTopoFilter,
      layout: {
        "text-field": ["get", "name"],
        "text-size": 12,
        "text-offset": [0, 0.6],
        "text-anchor": "top",
        "text-font": ["Open Sans Bold", "Arial Unicode MS Bold"],
      },
      paint: { "text-color": "#000", "text-halo-color": "#fff", "text-halo-width": 2 },
    });
    // Noms de tous les arrêts (topo + hors topo des lignes) dans une seule couche, à partir de z14.
    // Les gares hors topo sont nommées par le PMTiles (arrets-pm-label), pas ici.
    // Les parents regroupés ont leurs propres couches de noms (cf. plus bas) : parent à bas zoom, enfants à fort zoom.
    const labelFeatures = arrets
      .filter(a => a.type === "arret" && a.arret_latlng && !a.enfants?.length)
      .map(a => ({ type: "Feature", properties: { nom: a.arret_nom, topo: true, gare: arretIconMod.arretEstGare(a.types) }, geometry: { type: "Point", coordinates: lngLat(a.arret_latlng) } }));
    map.addSource("arrets-labels", { type: "geojson", data: { type: "FeatureCollection", features: labelFeatures } });
    // Gares / arrêts du topo nommés dès z12 ; arrêts hors topo dès z14 (sinon trop dense en ville).
    // Les noms du topo sont placés en priorité (symbol-sort-key) et gardent une marge anti-collision.
    // Les gares TER/TGV ont des couches à part, remontées en haut de pile (cf. moveLayer) : MapLibre place les symboles
    // de la couche la plus haute en premier, donc les gares l'emportent sur les autres arrêts de transport.
    // Noms de gares dès z8, à faible densité : forte marge anti-collision qui se resserre en zoomant (30 px à z8 → 8 px à z12).
    // Taille des noms de gares du topo : 10 px à z8 → 12 px (taille d'origine) à z12.
    const GARE_TEXT_SIZE = ["interpolate", ["linear"], ["zoom"], 8, 10, 12, 12];
    // Halo des noms de gares : 1 px à z8 → 2 px (valeur d'origine) à z12.
    const GARE_HALO_WIDTH = ["interpolate", ["linear"], ["zoom"], 8, 1, 12, 2];
    const GARE_PADDING = ["interpolate", ["linear"], ["zoom"], 8, 30, 12, 8];
    for (const [lid, topo, mz, gare] of [["arrets-labels", true, 12, false], ["arrets-labels-gares", true, 8, true], ["arrets-labels-hors", false, 14, false]])
    map.addLayer({
      id: lid, type: "symbol", source: "arrets-labels", minzoom: mz,
      filter: ["all", ["==", ["get", "topo"], topo], ["==", ["get", "gare"], gare]],
      layout: {
        "symbol-sort-key": topo ? 0 : 1,
        "text-padding": gare ? GARE_PADDING : 8,
        "text-max-width": 7,
        "text-field": ["get", "nom"],
        "text-size": gare ? GARE_TEXT_SIZE : 12,
        // Sous l'icône 24 px des arrêts du topo, sous le petit cercle des autres.
        "text-offset": ["case", ["get", "topo"], ["literal", [0, 1]], ["literal", [0, 0.8]]],
        "text-anchor": "top",
        "text-font": ["Open Sans Bold", "Arial Unicode MS Bold"],
      },
      paint: { "text-color": "#000", "text-halo-color": "#fff", "text-halo-width": gare ? GARE_HALO_WIDTH : 2 },
    });
    // Arrêts regroupés sous un parent (ex. les deux sens d'une station) : à bas zoom seul le parent est montré et nommé ;
    // à partir de GROUPE_ZOOM les enfants apparaissent (sans nom) avec une enveloppe (enveloppe convexe + buffer).
    const GROUPE_ZOOM = 16;
    const TEXT_FONT = ["Open Sans Bold", "Arial Unicode MS Bold"];
    const parentsGroupes = arrets.filter(a => a.enfants?.length && a.arret_latlng);
    const enfantFeatures = [];
    const enveloppeFeatures = [];
    const parentsLabelFeatures = [];
    const parentsHorsTopoFeatures = []; // parents sans accès falaise portant des lignes : un seul point à bas zoom
    parentsGroupes.forEach(p => {
      const pos = p.enfants.map(e => { const [lng, lat] = lngLat(e.arret_latlng); return { lat, lng }; });
      p.enfants.forEach((e, i) => enfantFeatures.push({
        type: "Feature", properties: { id: e.arret_id, parent: p.arret_id, nom: e.arret_nom, color: "#000" },
        geometry: { type: "Point", coordinates: [pos[i].lng, pos[i].lat] },
      }));
      const ring = arretGroupesMod.enveloppe(pos);
      if (ring) enveloppeFeatures.push({ type: "Feature", properties: { id: p.arret_id }, geometry: { type: "Polygon", coordinates: [ring] } });
      parentsLabelFeatures.push({ type: "Feature", properties: { nom: p.arret_nom, topo: p.type === "arret", gare: arretIconMod.arretEstGare(p.types) }, geometry: { type: "Point", coordinates: lngLat(p.arret_latlng) } });
      if (p.type !== "arret" && p.lignes.length && !arretIconMod.arretEstGare(p.types)) {
        parentsHorsTopoFeatures.push({ type: "Feature", properties: { id: p.arret_id, nom: p.arret_nom, color: "#000" }, geometry: { type: "Point", coordinates: lngLat(p.arret_latlng) } });
      }
    });
    map.addSource("arrets-groupes", { type: "geojson", data: { type: "FeatureCollection", features: enveloppeFeatures } });
    map.addLayer({ id: "arrets-groupes-fill", type: "fill", source: "arrets-groupes", minzoom: GROUPE_ZOOM,
      paint: { "fill-color": "#2563eb", "fill-opacity": 0.12 } }, "arrets-pm-circle");
    map.addLayer({ id: "arrets-groupes-line", type: "line", source: "arrets-groupes", minzoom: GROUPE_ZOOM,
      paint: { "line-color": "#2563eb", "line-width": 1.5, "line-opacity": 0.7 } }, "arrets-pm-circle");
    map.addSource("arrets-parents", { type: "geojson", data: { type: "FeatureCollection", features: parentsHorsTopoFeatures } });
    map.addLayer({ id: "arrets-parents", type: "circle", source: "arrets-parents", minzoom: STOPS_MIN_ZOOM, maxzoom: GROUPE_ZOOM,
      paint: { "circle-radius": 4.5, "circle-color": ["get", "color"], "circle-stroke-color": "#ffffff", "circle-stroke-width": 1.5 } });
    map.addSource("arrets-enfants", { type: "geojson", data: { type: "FeatureCollection", features: enfantFeatures } });
    map.addLayer({ id: "arrets-enfants", type: "circle", source: "arrets-enfants", minzoom: GROUPE_ZOOM,
      paint: { "circle-radius": 3.5, "circle-color": ["get", "color"], "circle-stroke-color": "#ffffff", "circle-stroke-width": 1.5 } });
    // Noms : seul le parent est nommé (dès z12, y compris quand les enfants sont éclatés). Collisions : défaut MapLibre.
    map.addSource("arrets-parents-labels", { type: "geojson", data: { type: "FeatureCollection", features: parentsLabelFeatures } });
    const labelPaint = { "text-color": "#000", "text-halo-color": "#fff", "text-halo-width": 2 };
    for (const [lid, gare] of [["arrets-parents-labels", false], ["arrets-parents-labels-gares", true]])
    map.addLayer({
      id: lid, type: "symbol", source: "arrets-parents-labels", minzoom: gare ? 8 : 12,
      filter: ["==", ["get", "gare"], gare],
      layout: { "symbol-sort-key": ["case", ["get", "topo"], 0, 1], "text-padding": gare ? GARE_PADDING : 8, "text-max-width": 7, "text-field": ["get", "nom"], "text-size": gare ? GARE_TEXT_SIZE : 12, "text-offset": ["case", ["get", "topo"], ["literal", [0, 1.15]], ["literal", [0, 0.8]]], "text-anchor": "top", "text-font": TEXT_FONT },
      paint: gare ? { ...labelPaint, "text-halo-width": GARE_HALO_WIDTH } : labelPaint,
    });
    // Ordre de priorité des noms (du moins au plus prioritaire, chaque moveLayer remonte en haut de pile)
    // (à rejouer quand « lignes-all-stops » est ajouté, sinon ses cercles passent devant les noms)
    const remonterNoms = () => ["arrets-labels-hors", "arrets-parents-labels", "arrets-labels", "arrets-labels-gares", "arrets-parents-labels-gares", "arrets-pm-label"]
      .forEach(id => map.moveLayer(id));
    remonterNoms();
    bindStopClick("arrets-parents");
    bindStopClick("arrets-enfants");
    // Couleur des arrêts regroupés : celle de leur ligne (connue au chargement des lignes, cf. chargerLignes)
    const colorDe = new Map(); // arret_id (enfant ou parent) -> couleur
    function colorerGroupes() {
      const recolor = (id, fs) => map.getSource(id)?.setData({ type: "FeatureCollection", features: fs.map(f => ({ ...f, properties: { ...f.properties, color: colorDe.get(f.properties.id) ?? "#000" } })) });
      recolor("arrets-enfants", enfantFeatures);
      recolor("arrets-parents", parentsHorsTopoFeatures);
    }

    // Lignes de transport dès z8 (tracé seul, largeur interpolée jusqu'à z14) ; arrêts hors topo dès STOPS_MIN_ZOOM.
    // Chargement paresseux : une seule requête, au premier passage à z8.
    const LIGNES_MIN_ZOOM = 8;
    let lignesChargees = false;
    function chargerLignes() {
      if (lignesChargees || map.getZoom() < LIGNES_MIN_ZOOM) return;
      lignesChargees = true;
      fetch("/api/fetch_lignes.php?geometry=1&arrets=1").then((r) => r.json()).then(({ lignes }) => {
      const lineFeatures = [];
      const stopFeatures = [];
      const topoIds = new Set(arrets.filter(a => a.type === "arret").map(a => a.arret_id));
      (lignes ?? []).forEach((l) => {
        const c = (l.couleur || "").trim();
        const color = c && CSS.supports("color", c) ? c : "#2563eb";
        if (l.geometry?.coordinates?.length) {
          lineFeatures.push({ type: "Feature", properties: { color, nom: l.nom || "", numero: l.numero || "" }, geometry: l.geometry });
        }
        (l.arrets ?? []).forEach((a) => {
          if (a.parent_id != null) {
            // Arrêt regroupé : dessiné par les couches « arrets-parents » (bas zoom) et « arrets-enfants » (fort zoom)
            if (!colorDe.has(a.id)) colorDe.set(a.id, color);
            if (!colorDe.has(a.parent_id)) colorDe.set(a.parent_id, color);
            return;
          }
          if (topoIds.has(a.id)) return;
          stopFeatures.push({ type: "Feature", properties: { nom: a.nom, color, gare: (a.types ?? []).some(t => t === "ter" || t === "tgv") }, geometry: { type: "Point", coordinates: [a.lng, a.lat] } });
        });
      });
      const layout = { "line-cap": "round", "line-join": "round" };
      map.addSource("lignes-all", { type: "geojson", data: { type: "FeatureCollection", features: lineFeatures } });
      map.addLayer({ id: "lignes-all-halo", type: "line", source: "lignes-all", minzoom: LIGNES_MIN_ZOOM, layout,
        paint: { "line-color": "#ffffff", "line-width": ["interpolate", ["linear"], ["zoom"], 8, 2, 14, 6], "line-opacity": 0.9 } }, "arrets-pm-circle");
      map.addLayer({ id: "lignes-all-line", type: "line", source: "lignes-all", minzoom: LIGNES_MIN_ZOOM, layout,
        paint: { "line-color": ["get", "color"], "line-width": ["interpolate", ["linear"], ["zoom"], 8, 1, 14, 3] } }, "arrets-pm-circle");
      // Labels : on ajoute les arrêts hors topo (hors gares TER/TGV, nommées par le PMTiles).
      stopFeatures.filter(f => !f.properties.gare).forEach((f) => {
        labelFeatures.push({ type: "Feature", properties: { nom: f.properties.nom, topo: false, gare: false }, geometry: f.geometry });
      });
      colorerGroupes();
      map.getSource("arrets-labels")?.setData({ type: "FeatureCollection", features: labelFeatures });
      map.addSource("lignes-all-stops", { type: "geojson", data: { type: "FeatureCollection", features: stopFeatures } });
      map.addLayer({ id: "lignes-all-stops", type: "circle", source: "lignes-all-stops", minzoom: STOPS_MIN_ZOOM,
        paint: { "circle-radius": 3.5, "circle-color": ["get", "color"], "circle-stroke-color": "#ffffff", "circle-stroke-width": 1.5 } });
      remonterNoms();
      // Clic sur le tracé : nom de la ligne. Le halo (plus large) sert de zone de clic.
      // Enregistré avant les arrêts : au croisement, la popup de l'arrêt l'emporte.
      // Même habillage que la bulle de survol des arrêts (.vg-gare-popup).
      const hoverPopup = new maplibregl.Popup({ className: "vg-gare-popup", anchor: "left", closeButton: false, closeOnClick: false, offset: 12, maxWidth: "none" });
      let ligneCliquee = false; // popup de clic ouvert : la bulle de survol reste éteinte jusqu'à la sortie de la ligne
      map.on("click", "lignes-all-halo", (e) => {
        ligneCliquee = true;
        hoverPopup.remove();
        const f = e.features[0];
        const titre = [f.properties.numero, f.properties.nom].filter(Boolean).join(" — ");
        if (!titre) return;
        openPopup(new maplibregl.Popup({ maxWidth: "300px" }).setHTML(escapeHtml(titre)), e.lngLat);
        e.preventDefault?.();
      });
      // Survol : nom de toutes les lignes sous le curseur (dédoublonnées), dans une bulle qui suit la souris.
      map.on("mousemove", "lignes-all-halo", (e) => {
        // Les marqueurs DOM (arrêts, falaises) vivent dans le conteneur du canvas : leurs événements
        // remontent à la carte. Curseur sur un marqueur → seule son infobulle s'affiche.
        if (e.originalEvent?.target?.closest?.(".maplibregl-marker")) { hoverPopup.remove(); return; }
        map.getCanvas().style.cursor = "pointer";
        if (ligneCliquee) return;
        const titres = [...new Set(e.features.map(f => [f.properties.numero, f.properties.nom].filter(Boolean).join(" — ")).filter(Boolean))];
        if (!titres.length) { hoverPopup.remove(); return; }
        hoverPopup.setLngLat(e.lngLat).setHTML(titres.map(escapeHtml).join("<br>")).addTo(map);
      });
      map.on("mouseleave", "lignes-all-halo", () => { map.getCanvas().style.cursor = ""; ligneCliquee = false; hoverPopup.remove(); });
      bindStopClick("lignes-all-stops");
      }).catch(() => { lignesChargees = false; }); // nouvel essai au prochain zoom
    }
    map.on("zoomend", chargerLignes);
    chargerLignes(); // carte ouverte directement à z8+ (URL, recherche…)
    map.on("click", "arrets-pm-circle", (e) => {
      const f = e.features[0];
      openPopup(
        new maplibregl.Popup({ maxWidth: "300px" }).setHTML(escapeHtml(f.properties.name || "")),
        f.geometry.coordinates
      );
      e.preventDefault?.();
    });
    map.on("mouseenter", "arrets-pm-circle", () => { map.getCanvas().style.cursor = "pointer"; });
    map.on("mouseleave", "arrets-pm-circle", () => { map.getCanvas().style.cursor = ""; });
  }

  map.on("load", async () => {
    // Charger les icônes
    await Promise.all([loadIcon("camping", CAMPING_SVG), loadIcon("gite", GITE_SVG)]);
    // Modules nécessaires aux couches d'arrêts (icônes, enveloppe des arrêts regroupés)
    [arretIconMod, arretGroupesMod] = await Promise.all([
      import("/js/components/map/arret-icon.js"),
      import("/js/components/map/arrets-groupes.js"),
    ]);
    addOverlays();
    addFalaiseLabelLayers();
    addArretDotLayers();
    // Premier rendu des marqueurs DOM
    renderFalaises();
    renderArrets();
  });
</script>

<script>
  // ============================================================
  // Recherche, filtres, info-ready (Vue events)
  // ============================================================
  window.addEventListener('velogrimpe:search-select', (e) => {
    const { id, type } = e.detail;
    document.getElementById("map").scrollIntoView({ behavior: "smooth", block: "nearest" });
    let item = null;
    if (type === "falaise") item = falaises.find(f => f.falaise_id === id);
    else if (type === "arret") item = arrets.find(g => g.arret_id === id);
    if (!item) return;

    if (item.type === "falaise_hors_topo") {
      setFalaiseHTMarker(item, "normal");
      map.flyTo({ center: lngLat(item.falaise_latlng), zoom: 12, duration: 500 });
      setTimeout(() => item._popup && openPopup(item._popup, lngLat(item.falaise_latlng)), 600);
      return;
    }
    if (item.type === "arret_hors_topo") {
      map.flyTo({ center: lngLat(item.arret_latlng), zoom: 11, duration: 500 });
      setTimeout(() => {
        openPopup(
          new maplibregl.Popup({ maxWidth: "300px" }).setHTML(escapeHtml(item.arret_nom)),
          lngLat(item.arret_latlng)
        );
      }, 600);
      return;
    }
    // Simulate click
    if (item.marker) {
      const el = item.marker.getElement();
      el.dispatchEvent(new MouseEvent("click", { bubbles: true, cancelable: true }));
    }
  });

  // Filtres Vue
  const falaisesDuTopo = falaises.filter(f => f.accessFiltre.length > 0);
  const falaisesHorsTopo = falaises.filter(f => f.accessFiltre.length === 0);

  // Altitude (m) dans l'intervalle [min, max] (bornes incluses, optionnelles).
  // Altitude inconnue (null) exclue dès qu'une borne est définie.
  const altitudeMatches = (altitude, min, max) => {
    if (min === null && max === null) return true;
    if (altitude === null || altitude === undefined || altitude === "") return false;
    const a = Number(altitude);
    if (!Number.isFinite(a)) return false;
    return (min === null || a >= min) && (max === null || a <= max);
  };

  const applyVueFilters = (filters) => {
    const expoN = filters.exposition.includes('N');
    const expoE = filters.exposition.includes('E');
    const expoS = filters.exposition.includes('S');
    const expoO = filters.exposition.includes('O');
    const cot40 = filters.cotations.includes('40');
    const cot50 = filters.cotations.includes('50');
    const cot59 = filters.cotations.includes('59');
    const cot60 = filters.cotations.includes('60');
    const cot69 = filters.cotations.includes('69');
    const cot70 = filters.cotations.includes('70');
    const cot79 = filters.cotations.includes('79');
    const cot80 = filters.cotations.includes('80');
    const couenne = filters.typeVoies.couenne;
    const avecgv = filters.typeVoies.grandeVoie;
    const bloc = filters.typeVoies.bloc;
    const psychobloc = filters.typeVoies.psychobloc;
    const apiedPossible = filters.velo.apiedPossible;
    const tempsMaxVelo = filters.velo.tempsMax;
    const distMaxVelo = filters.velo.distMax;
    const denivMaxVelo = filters.velo.denivMax;
    const tempsMaxTrain = filters.train.tempsMax;
    const nbCorrespMax = filters.train.correspMax !== null ? filters.train.correspMax : 10;
    const terOnly = filters.train.terOnly;
    const tempsMaxMA = filters.approche.tempsMax;
    const tempsMaxTV = filters.total.tempsTV;
    const tempsMaxTVA = filters.total.tempsTVA;
    const ville = filters.villeId;
    const villeSelected = ville !== null;
    const nbVoies = filters.nbVoiesMin;
    const altMin = filters.altitude.min;
    const altMax = filters.altitude.max;
    const altFiltered = altMin !== null || altMax !== null;

    const expoFiltered = [expoN, expoE, expoS, expoO].some(e => e);
    const cotFiltered = [cot40, cot50, cot59, cot60, cot69, cot70, cot79, cot80].some(e => e);
    const typeVoiesFiltered = couenne || avecgv || bloc || psychobloc;

    if (!expoFiltered && !altFiltered && !cotFiltered && !typeVoiesFiltered && nbVoies === 0 && !apiedPossible
      && tempsMaxVelo === null && denivMaxVelo === null && distMaxVelo === null && tempsMaxMA === null && !villeSelected) {
      falaises.forEach(f => { f.filteredOut = false; });
    } else {
      falaisesHorsTopo.forEach(f => { f.filteredOut = false; });
      falaisesDuTopo.forEach(falaise => {
        const estCotationsCompatible = (
          // Exclure les falaises sans cotation min/max renseignée quand on filtre par cotation
          !!falaise.falaise_cotmin && !!falaise.falaise_cotmax
          && (!cot40 || ("4+".localeCompare(falaise.falaise_cotmin) >= 0))
          && (!cot50 || ("5-".localeCompare(falaise.falaise_cotmin) >= 0 && falaise.falaise_cotmax.localeCompare("5-") >= 0))
          && (!cot59 || ("5+".localeCompare(falaise.falaise_cotmin) >= 0 && falaise.falaise_cotmax.localeCompare("5+") >= 0))
          && (!cot60 || ("6-".localeCompare(falaise.falaise_cotmin) >= 0 && falaise.falaise_cotmax.localeCompare("6-") >= 0))
          && (!cot69 || ("6+".localeCompare(falaise.falaise_cotmin) >= 0 && falaise.falaise_cotmax.localeCompare("6+") >= 0))
          && (!cot70 || ("7-".localeCompare(falaise.falaise_cotmin) >= 0 && falaise.falaise_cotmax.localeCompare("7-") >= 0))
          && (!cot79 || ("7+".localeCompare(falaise.falaise_cotmin) >= 0 && falaise.falaise_cotmax.localeCompare("7+") >= 0))
          && (!cot80 || (falaise.falaise_cotmax.localeCompare("8-") >= 0))
        );
        const estTrainCompatible = falaise.accessFiltre.some(it => {
          const train = it.villes.find(v => v.ville_id === ville);
          return train && (
            (tempsMaxTrain === null || train.temps <= tempsMaxTrain)
            && (nbCorrespMax === 10 || train.nCorresp <= nbCorrespMax)
            && (!terOnly || parseInt(train.train_tgv || 0) === 0)
            && (tempsMaxTV === null || train.tempsTrainVelo <= tempsMaxTV)
            && (tempsMaxTVA === null || train.tempsTotal <= tempsMaxTVA)
          );
        });
        const estNbVoiesCompatible = (parseInt(falaise.falaise_nbvoies) >= nbVoies) || nbVoies === 0;
        const estTypeVoiesCompatible = (
          (couenne && !!!parseInt(falaise.falaise_bloc))
          || (avecgv && !!falaise.falaise_gvnb)
          || (bloc && parseInt(falaise.falaise_bloc) === 1)
          || (psychobloc && parseInt(falaise.falaise_bloc) === 2)
        );

        if (
          (!expoFiltered || (
            (expoN && (falaise.falaise_exposhort1.includes("'N") || falaise.falaise_exposhort2.includes("'N")))
            || (expoE && (falaise.falaise_exposhort1.match(/('E|'NE'|'SE')/) || falaise.falaise_exposhort2.match(/('E|'NE'|'SE')/)))
            || (expoS && (falaise.falaise_exposhort1.includes("'S") || falaise.falaise_exposhort2.includes("'S")))
            || (expoO && (falaise.falaise_exposhort1.match(/('O|'NO'|'SO')/) || falaise.falaise_exposhort2.match(/('O|'NO'|'SO')/)))
          ))
          && altitudeMatches(falaise.falaise_altitude, altMin, altMax)
          && (!cotFiltered || estCotationsCompatible)
          && (tempsMaxMA === null || parseInt(falaise.falaise_maa || 0) <= tempsMaxMA)
          && estNbVoiesCompatible
          && (!typeVoiesFiltered || estTypeVoiesCompatible)
          && (!villeSelected || estTrainCompatible)
          && falaise.accessFiltre.some(it => {
            const duration = calculate_time(it);
            return (
              (tempsMaxVelo === null || duration <= tempsMaxVelo)
              && (denivMaxVelo === null || parseInt(it.velo_dplus) <= denivMaxVelo)
              && (distMaxVelo === null || parseFloat(it.velo_km) <= distMaxVelo)
              && (!apiedPossible || falaise.pieton.length > 0 || it.velo_apiedpossible === "1")
            );
          })
        ) {
          falaise.filteredOut = false;
        } else {
          falaise.filteredOut = true;
        }
      });
    }
    info_update();
    renderFalaises();
  };

  window.addEventListener('velogrimpe:filters', (e) => applyVueFilters(e.detail));
  window.addEventListener('velogrimpe:info-ready', () => info_update());
</script>

<!-- Vue.js Map Filters (search + filters control) -->
<script type="module" src="/dist/carte-map-filters.js"></script>
<!-- Vue.js Info Panel -->
<script type="module" src="/dist/carte-info.js"></script>

</html>
