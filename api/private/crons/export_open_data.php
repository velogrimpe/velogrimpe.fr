<?php
// Emit the shortest float representation that round-trips (e.g. 3.8, not
// 3.79999999999998) so coordinates and distances stay clean in the GeoJSON,
// regardless of the server's default serialize_precision.
ini_set('serialize_precision', '-1');

$config = require $_SERVER['DOCUMENT_ROOT'] . '/../config.php';
$vg_token = $config["vg_token"];
// Check that Authorization header is and equal to config["admin_token"]

// Allow CORS from all origins
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: authorization, Authorization');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
  http_response_code(200);
  exit;
}
// Allow only GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
  http_response_code(405);
  echo json_encode(['error' => 'Method Not Allowed']);
  exit;
}

// Get Authorization header
$headers = getallheaders();
$authHeader = $headers['authorization'] ?? $headers['Authorization'] ?? null;

// Replace this with your actual token
$validToken = 'Bearer ' . $vg_token;

if (!$authHeader || $authHeader !== $validToken) {
  http_response_code(401);
  echo json_encode([
    'error' => 'Unauthorized',
  ]);
  exit;
}

// add a pageview
require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/pv.php';
sendEvent($_SERVER['REQUEST_URI'], "vg", "vg-crons", 'event: export-open-data');

// Cron logic
require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/paths.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/velo_lib.php'; // velo_gpx_rel()
require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/schema.php';   // VG_BASE
require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/arrets_lib.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/lignes_lib.php'; // LIGNE_SELECT, ligne_format()
require_once $_SERVER['DOCUMENT_ROOT'] . '/database/velogrimpe.php';

/** Dossier de données des exports, au sens de lib/paths.php. */
const OPEN_DATA_DIR = 'open-data';

// Préflight avant l'agrégation : inutile de passer ~30 s à construire les
// collections si le dossier de destination n'est pas écrivable.
vg_data_prepare(OPEN_DATA_DIR);

// Attribution embarquée sur chaque Feature : les membres racine du
// FeatureCollection ne sont lus par aucun client carto (Leaflet/MapLibre/uMap),
// alors qu'une propriété de feature survit aux popups uMap, à QGIS/ogr2ogr et
// aux ré-exports.
$ATTRIBUTION = '© velogrimpe.fr et contributeurs — CC BY-SA 4.0 / ODbL 1.0';

// Parse un fichier GPX en géométrie GeoJSON. Retourne une LineString (un seul
// segment) ou une MultiLineString (plusieurs segments), coordonnées au format
// [lon, lat, ele?] arrondies, ou null si aucun point de tracé exploitable.
//
// Robustesse vis-à-vis des formats hétérogènes du dossier (Openrunner, Komoot,
// GraphHopper, gpxpy…) :
//  - tracés <trk>/<trkseg>/<trkpt> et, à défaut, routes <rte>/<rtept> ;
//  - namespace par défaut GPX 1/0 ou 1/1 (SimpleXML lit les enfants par nom) ;
//  - point ignoré si lat/lon absents ;
//  - élévation incluse uniquement si TOUS les points en ont une : on évite de
//    mélanger des positions 2D et 3D dans une même géométrie (GeoJSON invalide
//    pour les parseurs stricts).
function gpx_to_geometry(string $path): ?array
{
  $xml = @simplexml_load_file($path);
  if ($xml === false) {
    return null;
  }

  // Collecte les points bruts (lat/lon/ele) par segment, sans décider encore de
  // la dimensionnalité.
  $rawSegments = [];
  $collect = function ($points) {
    $pts = [];
    foreach ($points as $pt) {
      if (!isset($pt['lat']) || !isset($pt['lon'])) {
        continue;
      }
      $hasEle = isset($pt->ele) && (string) $pt->ele !== '';
      $pts[] = [
        'lon' => round((float) $pt['lon'], 6),
        'lat' => round((float) $pt['lat'], 6),
        'ele' => $hasEle ? round((float) $pt->ele, 1) : null,
      ];
    }
    return $pts;
  };

  foreach ($xml->trk as $trk) {
    foreach ($trk->trkseg as $seg) {
      $pts = $collect($seg->trkpt);
      if (count($pts) >= 2) {
        $rawSegments[] = $pts;
      }
    }
  }
  if (empty($rawSegments)) {
    foreach ($xml->rte as $rte) {
      $pts = $collect($rte->rtept);
      if (count($pts) >= 2) {
        $rawSegments[] = $pts;
      }
    }
  }

  if (empty($rawSegments)) {
    return null;
  }

  // 3D seulement si chaque point de chaque segment porte une élévation.
  $includeEle = true;
  foreach ($rawSegments as $pts) {
    foreach ($pts as $p) {
      if ($p['ele'] === null) {
        $includeEle = false;
        break 2;
      }
    }
  }

  $segments = array_map(function ($pts) use ($includeEle) {
    return array_map(function ($p) use ($includeEle) {
      return $includeEle ? [$p['lon'], $p['lat'], $p['ele']] : [$p['lon'], $p['lat']];
    }, $pts);
  }, $rawSegments);

  if (count($segments) === 1) {
    return ['type' => 'LineString', 'coordinates' => $segments[0]];
  }
  return ['type' => 'MultiLineString', 'coordinates' => $segments];
}

// Falaises export to geojson
$falaises = $mysqli->query("SELECT
  falaise_id as id,
  falaise_nom as nom,
  falaise_nomformate as nomformate,
  falaise_latlng as latlng,
  falaise_zonename as zone,
  falaise_deptcode as dept,
  falaise_deptname as deptname,
  falaise_exposhort1 as exposhort1,
  falaise_exposhort2 as exposhort2,
  falaise_cotmin as cotmin,
  falaise_cotmax as cotmax,
  falaise_maa as maa,
  falaise_mar as mar,
  falaise_topo as topo,
  falaise_expotxt as expotxt,
  falaise_matxt as matxt,
  falaise_voies as voies,
  falaise_gvtxt as gvtxt,
  falaise_gvnb as gvnb,
  falaise_rq as rq,
  falaise_fermee as fermee,
  falaise_bloc as bloc,
  falaise_nbvoies as nbvoies
  from falaises")->fetch_all(MYSQLI_ASSOC);

// Pre-load all bike itineraries + their departure station, grouped by falaise.
// Reuse the velo/gares join from fetch_sortie_velos.php but without any public
// filter and for every crag (open data exports everything).
$velosByFalaise = [];
$veloResult = $mysqli->query("SELECT
  v.acces_id AS velo_id,
  v.falaise_id,
  v.depart_slug AS velo_depart,
  v.arrivee_slug AS velo_arrivee,
  v.variante_formate AS velo_varianteformate,
  v.km AS velo_km,
  v.dplus AS velo_dplus,
  v.dmoins AS velo_dmoins,
  v.description AS velo_descr,
  v.lien_openrunner AS velo_openrunner,
  v.variante AS velo_variante,
  " . acces_a_pied_sql('v') . " AS velo_apiedpossible,
  a.nom AS gare_nom,
  a.commune AS gare_commune,
  CONCAT(ST_Y(a.loc), ',', ST_X(a.loc)) AS gare_latlng,
  re.ref AS gare_codeuic,
  a.tgv AS gare_tgv
  FROM acces_falaise v
  LEFT JOIN arrets a ON v.arret_id = a.id
  LEFT JOIN references_externes re ON re.arret_id = a.id AND re.source = 'sncf'
  WHERE v.type = 'velo' AND v.public >= 0
  ORDER BY v.falaise_id, v.km ASC")->fetch_all(MYSQLI_ASSOC);

// Lookup falaise_id => nom pour étiqueter les tracés vélo sans relancer de requête.
$falaiseNomById = [];
foreach ($falaises as $f) {
  $falaiseNomById[$f['id']] = $f['nom'];
}

// Collection des tracés vélo (géométrie issue des GPX), à exporter à part : un
// fichier de Point (falaises) + un fichier de LineString (itinéraires) est plus
// digeste pour les clients carto qu'un GeoJSON mixant les types de géométrie.
$itinerairesGeojson = [
  'type' => 'FeatureCollection',
  'license' => 'CC BY-SA 4.0 et ODbL 1.0',
  'license_note' => 'Le contenu éditorial (descriptions, remarques) est sous CC BY-SA 4.0 ; la base de données (faits : coordonnées, distances, dénivelés, gares) est sous ODbL 1.0. Attribution : © velogrimpe.fr et contributeurs.',
  'license_url_cc' => 'https://creativecommons.org/licenses/by-sa/4.0/',
  'license_url_odbl' => 'https://opendatacommons.org/licenses/odbl/1-0/',
  'attribution' => '© velogrimpe.fr et contributeurs',
  'features' => [],
];
// Tracés sans fichier GPX exploitable. On garde de quoi les retrouver (velo_id,
// falaise, nom de fichier attendu) : un simple compteur oblige à re-croiser les
// exports à la main pour savoir lequel est en cause.
$gpxSansTrace = [];

foreach ($veloResult as $velo) {
  $itineraire = [
    'distance_km' => $velo['velo_km'] !== null ? round((float) $velo['velo_km'], 1) : null,
    'denivele_positif' => $velo['velo_dplus'] !== null ? (int) $velo['velo_dplus'] : null,
    'denivele_negatif' => $velo['velo_dmoins'] !== null ? (int) $velo['velo_dmoins'] : null,
    'a_pied_possible' => (bool) $velo['velo_apiedpossible'],
    'variante' => $velo['velo_variante'],
    'description' => $velo['velo_descr'],
    'openrunner' => $velo['velo_openrunner'] ?: null,
  ];
  if (!empty($velo['gare_nom'])) {
    $gare = [
      'nom' => $velo['gare_nom'],
      'commune' => $velo['gare_commune'],
      'code_uic' => $velo['gare_codeuic'] ?: null,
      'tgv' => (bool) $velo['gare_tgv'],
    ];
    if (!empty($velo['gare_latlng']) && strpos($velo['gare_latlng'], ',') !== false) {
      [$glat, $glng] = explode(',', $velo['gare_latlng']);
      $gare['coordonnees'] = [round((float) $glng, 6), round((float) $glat, 6)];
    }
    $itineraire['gare_depart'] = $gare;
  }
  $velosByFalaise[$velo['falaise_id']][] = $itineraire;

  // Tracé GPX : même convention de nommage que falaise.php / paths.js
  // ({velo_id}_{depart}_{arrivee}_{varianteformate}.gpx). Les itinéraires sans
  // GPX (ou GPX vide) sont simplement omis de l'export géométrique.
  $gpxRel = velo_gpx_rel((int) $velo['velo_id'], $velo['velo_depart'], $velo['velo_arrivee'], (string) $velo['velo_varianteformate']);
  $gpxPath = vg_data_path($gpxRel);
  $geometry = is_file($gpxPath) ? gpx_to_geometry($gpxPath) : null;
  if ($geometry === null) {
    $gpxSansTrace[] = [
      'acces_id' => (int) $velo['velo_id'],
      'falaise_id' => (int) $velo['falaise_id'],
      'falaise_nom' => $falaiseNomById[$velo['falaise_id']] ?? null,
      'gpx_attendu' => $gpxRel,
      'raison' => is_file($gpxPath) ? 'GPX illisible ou sans point' : 'fichier absent',
    ];
    continue;
  }
  $itinerairesGeojson['features'][] = [
    'type' => 'Feature',
    'properties' => array_merge(
      [
        'acces_id' => (int) $velo['velo_id'],
        'falaise_id' => (int) $velo['falaise_id'],
        'falaise_nom' => $falaiseNomById[$velo['falaise_id']] ?? null,
        'attribution' => $ATTRIBUTION,
        'url' => 'https://velogrimpe.fr/falaise.php?falaise_id=' . (int) $velo['falaise_id'],
        'gpx_url' => VG_BASE . vg_data_url($gpxRel),
      ],
      $itineraire
    ),
    'geometry' => $geometry,
  ];
}

// Tracés des accès à pied (acces_falaise.type = 'pied'), exportés à part dans
// itineraires-pied.geojson : ce ne sont pas des itinéraires vélo (le fichier
// itineraires-velo.geojson reste inchangé pour les consommateurs externes). Même
// convention de nommage des GPX. Seuls les accès à pied AVEC un GPX exploitable
// sont exportés : la plupart n'en ont pas (simple lien arrêt → falaise), ce
// n'est pas une anomalie et on ne les liste donc pas dans le bilan.
$itinerairesPiedGeojson = [
  'type' => 'FeatureCollection',
  'license' => $itinerairesGeojson['license'],
  'license_note' => $itinerairesGeojson['license_note'],
  'license_url_cc' => $itinerairesGeojson['license_url_cc'],
  'license_url_odbl' => $itinerairesGeojson['license_url_odbl'],
  'attribution' => $itinerairesGeojson['attribution'],
  'features' => [],
];
$piedResult = $mysqli->query("SELECT
  p.acces_id,
  p.falaise_id,
  p.depart_slug,
  p.arrivee_slug,
  p.variante_formate,
  p.km,
  p.dplus,
  p.dmoins,
  p.description,
  p.lien_openrunner,
  p.variante,
  a.nom AS arret_nom,
  a.commune AS arret_commune,
  CONCAT(ST_Y(a.loc), ',', ST_X(a.loc)) AS arret_latlng
  FROM acces_falaise p
  LEFT JOIN arrets a ON p.arret_id = a.id
  WHERE p.type = 'pied' AND p.public >= 0
  ORDER BY p.falaise_id, p.km ASC")->fetch_all(MYSQLI_ASSOC);

foreach ($piedResult as $pied) {
  $gpxRel = velo_gpx_rel((int) $pied['acces_id'], $pied['depart_slug'], $pied['arrivee_slug'], (string) $pied['variante_formate']);
  $gpxPath = vg_data_path($gpxRel);
  $geometry = is_file($gpxPath) ? gpx_to_geometry($gpxPath) : null;
  if ($geometry === null) {
    continue;
  }
  $props = [
    'acces_id' => (int) $pied['acces_id'],
    'falaise_id' => (int) $pied['falaise_id'],
    'falaise_nom' => $falaiseNomById[$pied['falaise_id']] ?? null,
    'attribution' => $ATTRIBUTION,
    'url' => 'https://velogrimpe.fr/falaise.php?falaise_id=' . (int) $pied['falaise_id'],
    'gpx_url' => VG_BASE . vg_data_url($gpxRel),
    'distance_km' => $pied['km'] !== null ? round((float) $pied['km'], 1) : null,
    'denivele_positif' => $pied['dplus'] !== null ? (int) $pied['dplus'] : null,
    'denivele_negatif' => $pied['dmoins'] !== null ? (int) $pied['dmoins'] : null,
    'variante' => $pied['variante'],
    'description' => $pied['description'],
    'openrunner' => $pied['lien_openrunner'] ?: null,
  ];
  if (!empty($pied['arret_nom'])) {
    $arret = ['nom' => $pied['arret_nom'], 'commune' => $pied['arret_commune']];
    if (!empty($pied['arret_latlng']) && strpos($pied['arret_latlng'], ',') !== false) {
      [$alat, $alng] = explode(',', $pied['arret_latlng']);
      $arret['coordonnees'] = [round((float) $alng, 6), round((float) $alat, 6)];
    }
    $props['arret_depart'] = $arret;
  }
  $itinerairesPiedGeojson['features'][] = [
    'type' => 'Feature',
    'properties' => $props,
    'geometry' => $geometry,
  ];
}

// Pre-load external partner links (oblyk, etc.), grouped by falaise.
$liensByFalaise = [];
$liensResult = $mysqli->query("SELECT falaise_id, site, site_url, site_name FROM falaises_liens")->fetch_all(MYSQLI_ASSOC);
foreach ($liensResult as $lien) {
  $liensByFalaise[$lien['falaise_id']][] = [
    'site' => $lien['site'],
    'url' => $lien['site_url'],
    'nom' => $lien['site_name'] ?: null,
  ];
}

// Pre-load stops linked to crags by foot (acces_falaise type 'pied', cf. Lot 2 / 8quater —
// anciennement bus_arrets_falaise/bus_arrets). Grouped by falaise. A stop can
// serve several crags: its entry is built once then reused. Les lignes de transport
// (lignes_transport) qui desservent l'arrêt y sont embarquées, sans géométrie (cf. lignes.geojson).
$arretEntryById = [];
$arretFalaises = []; // [ [falaise_id, arret_id], ... ]
$arretRows = $mysqli->query("SELECT baf.falaise_id, a.id, a.nom, a.description, re.ref AS osm_id,
    ST_Y(a.loc) AS lat, ST_X(a.loc) AS lng
  FROM acces_falaise baf
  JOIN arrets a ON a.id = baf.arret_id
  LEFT JOIN references_externes re ON re.arret_id = a.id AND re.source = 'osm'
  WHERE baf.type = 'pied'
  ORDER BY baf.falaise_id, a.nom")->fetch_all(MYSQLI_ASSOC);
foreach ($arretRows as $r) {
  $aid = (int) $r['id'];
  if (!isset($arretEntryById[$aid])) {
    $arretEntryById[$aid] = [
      'id' => $aid,
      'nom' => $r['nom'],
      'description' => $r['description'],
      'osm_id' => $r['osm_id'] ?: null,
      'coordonnees' => [round((float) $r['lng'], 6), round((float) $r['lat'], 6)],
    ];
  }
  $arretFalaises[] = [(int) $r['falaise_id'], $aid];
}

// Lignes de transport (BTT / bus : lignes_transport, Lot 7) : leurs arrêts desservis, puis un
// export dédié avec la géométrie (lignes.geojson). Les anciennes lignes/liaisons bus_* ne sont plus exportées.
$lignesParArret = [];  // arret_id => [ligne (sans géométrie), ... ]
$lignesGeojson = [
  'type' => 'FeatureCollection',
  'license' => 'CC BY-SA 4.0 et ODbL 1.0',
  'license_note' => 'Le contenu éditorial (descriptions, remarques) est sous CC BY-SA 4.0 ; la base de données (faits : coordonnées, distances, dénivelés, gares) est sous ODbL 1.0. Attribution : © velogrimpe.fr et contributeurs.',
  'license_url_cc' => 'https://creativecommons.org/licenses/by-sa/4.0/',
  'license_url_odbl' => 'https://opendatacommons.org/licenses/odbl/1-0/',
  'attribution' => '© velogrimpe.fr et contributeurs',
  'features' => [],
];
$arretIdsParLigne = [];
// Les lignes desservent les arrêts enfants, qui ne sont pas exportés : elles sont rattachées à leur parent
foreach ($mysqli->query("SELECT DISTINCT alt.ligne_id, COALESCE(a.parent_id, a.id) AS arret_id
    FROM arrets_lignes_transport alt JOIN arrets a ON a.id = alt.arret_id
    ORDER BY alt.ligne_id, arret_id")->fetch_all(MYSQLI_ASSOC) as $r) {
  $arretIdsParLigne[(int) $r['ligne_id']][] = (int) $r['arret_id'];
}
foreach ($mysqli->query(LIGNE_SELECT . " ORDER BY id")->fetch_all(MYSQLI_ASSOC) as $row) {
  $ligne = ligne_format($row, false);
  $arretIds = $arretIdsParLigne[$ligne['id']] ?? [];
  foreach ($arretIds as $aid) {
    $lignesParArret[$aid][] = $ligne;
  }
  $lignesGeojson['features'][] = [
    'type' => 'Feature',
    'properties' => $ligne + ['arret_ids' => $arretIds, 'attribution' => $ATTRIBUTION],
    'geometry' => $row['geojson'] !== null ? json_decode($row['geojson'], true) : null,
  ];
}
foreach ($arretEntryById as $aid => $entry) {
  $arretEntryById[$aid]['lignes'] = $lignesParArret[$aid] ?? [];
}
$arretsByFalaise = [];
foreach ($arretFalaises as [$fid, $aid]) {
  $arretsByFalaise[$fid][] = $arretEntryById[$aid];
}

$geojson = [
  'type' => 'FeatureCollection',
  'license' => 'CC BY-SA 4.0 et ODbL 1.0',
  'license_note' => 'Le contenu éditorial (descriptions, remarques) est sous CC BY-SA 4.0 ; la base de données (faits : coordonnées, distances, dénivelés, gares) est sous ODbL 1.0. Attribution : © velogrimpe.fr et contributeurs.',
  'license_url_cc' => 'https://creativecommons.org/licenses/by-sa/4.0/',
  'license_url_odbl' => 'https://opendatacommons.org/licenses/odbl/1-0/',
  'attribution' => '© velogrimpe.fr et contributeurs',
  'features' => [],
];

// Merged collection of every crag's geometric topo details (sectors, parkings,
// approaches, bike access…), each feature tagged with its falaise_id.
$detailsGeojson = [
  'type' => 'FeatureCollection',
  'license' => 'CC BY-SA 4.0 et ODbL 1.0',
  'license_note' => 'Le contenu éditorial (descriptions, remarques) est sous CC BY-SA 4.0 ; la base de données (faits : coordonnées, distances, dénivelés, gares) est sous ODbL 1.0. Attribution : © velogrimpe.fr et contributeurs.',
  'license_url_cc' => 'https://creativecommons.org/licenses/by-sa/4.0/',
  'license_url_odbl' => 'https://opendatacommons.org/licenses/odbl/1-0/',
  'attribution' => '© velogrimpe.fr et contributeurs',
  'features' => [],
];
foreach ($falaises as $falaise) {
  $lat = explode(',', $falaise['latlng'])[0];
  $lng = explode(',', $falaise['latlng'])[1];
  $properties = [
    'id' => (int) $falaise['id'],
    'nom' => $falaise['nom'],
    'attribution' => $ATTRIBUTION,
    'url' => 'https://velogrimpe.fr/falaise.php?falaise_id=' . (int) $falaise['id'],
    'zone' => $falaise['zone'],
    'departement_code' => $falaise['dept'],
    'departement_nom' => $falaise['deptname'],
    'exposition' => $falaise['exposhort1'],
    'exposition_secondaire' => $falaise['exposhort2'],
    'cotation_min' => $falaise['cotmin'],
    'cotation_max' => $falaise['cotmax'],
    'code_nbvoies' => (int) $falaise['nbvoies'],
    'bloc_type' => (int) $falaise['bloc'],
    'nb_grandes_voies' => $falaise['gvnb'],
    'topo' => $falaise['topo'] !== '' ? $falaise['topo'] : null,
    'fermee' => $falaise['fermee'] !== '',
    'approche_aller' => $falaise['maa'],
    'approche_retour' => $falaise['mar'],
    'description_exposition' => $falaise['expotxt'],
    'description_approche' => $falaise['matxt'],
    'description_voies' => $falaise['voies'],
    'description_grandes_voies' => $falaise['gvtxt'],
    'remarques' => $falaise['rq'],
    'itineraires_velo' => $velosByFalaise[$falaise['id']] ?? [],
    'liens_externes' => $liensByFalaise[$falaise['id']] ?? [],
    'arrets_bus' => $arretsByFalaise[$falaise['id']] ?? [],
  ];

  // Link to the geometric topo details file only when it exists, and merge its
  // features into the global details collection (tagging each with falaise_id).
  $details_file = vg_data_path('barres/' . $falaise['id'] . '_' . $falaise['nomformate'] . '.geojson');
  if (file_exists($details_file)) {
    $properties['details_url'] = VG_BASE . vg_data_url('barres/' . $falaise['id'] . '_' . $falaise['nomformate'] . '.geojson');

    $details_content = json_decode(file_get_contents($details_file), true);
    if (is_array($details_content) && !empty($details_content['features']) && is_array($details_content['features'])) {
      foreach ($details_content['features'] as $detail_feature) {
        if (!is_array($detail_feature)) {
          continue;
        }
        $detail_props = $detail_feature['properties'] ?? [];
        // "falaise_voisine" features carry their own falaise_id pointing to the
        // neighbouring crag; preserve it under a distinct key so the injected
        // parent falaise_id stays authoritative for traceability.
        if (isset($detail_props['falaise_id'])) {
          $detail_props['voisine_falaise_id'] = $detail_props['falaise_id'];
        }
        // Prepend the parent falaise_id / falaise_nom (authoritative) and the
        // attribution (overridable order: injected last to stay authoritative).
        $detail_feature['properties'] = array_merge(
          [
            'falaise_id' => (int) $falaise['id'],
            'falaise_nom' => $falaise['nom'],
            'attribution' => $ATTRIBUTION,
          ],
          $detail_props,
          [
            'falaise_id' => (int) $falaise['id'],
            'attribution' => $ATTRIBUTION,
          ]
        );
        $detailsGeojson['features'][] = $detail_feature;
      }
    }
  }

  $feature = [
    'type' => 'Feature',
    'properties' => $properties,
    'geometry' => [
      'type' => 'Point',
      // explode and cast to float rounded to 6 decimals and reverse order for geojson [lng, lat]
      'coordinates' => [
        round((float) $lng, 6),
        round((float) $lat, 6),
      ],
    ],
  ];
  $geojson['features'][] = $feature;
}

// Arrêts multimodaux (référentiel complet hors arrêts supprimés) : un point
// par arrêt (gare TER/TGV, bus, tram, téléphérique — cf. `arrets_lib.php`),
// avec commune/code INSEE/CP, codes d'identification (SNCF, OSM)
// (cf. Lot 2 — remplace l'ancien export `gares.geojson`, limité aux gares).
//
// Remarque : le nom du département (ex. "AIN", ancienne `gares.gare_departement`) n'existe plus
// (la table `gares` est supprimée) : ni ici ni dans `gare.departement` des itinéraires vélo. À
// réintroduire au besoin via une table code_insee -> département.
$arretsGeojson = [
  'type' => 'FeatureCollection',
  'license' => 'CC BY-SA 4.0 et ODbL 1.0',
  'license_note' => 'Le contenu éditorial (descriptions, remarques) est sous CC BY-SA 4.0 ; la base de données (faits : coordonnées, distances, dénivelés, gares) est sous ODbL 1.0. Attribution : © velogrimpe.fr et contributeurs.',
  'license_url_cc' => 'https://creativecommons.org/licenses/by-sa/4.0/',
  'license_url_odbl' => 'https://opendatacommons.org/licenses/odbl/1-0/',
  'attribution' => '© velogrimpe.fr et contributeurs',
  'features' => [],
];
$refsResult = $mysqli->query("SELECT arret_id, source, ref FROM references_externes WHERE source IN ('sncf', 'osm')")->fetch_all(MYSQLI_ASSOC);
$refsByArret = [];
foreach ($refsResult as $ref) {
  $refsByArret[(int) $ref['arret_id']][$ref['source']] = $ref['ref'];
}
$arretsResult = $mysqli->query("SELECT " . ARRET_SELECT_FIELDS . " FROM arrets WHERE deleted = 0 AND parent_id IS NULL ORDER BY id")->fetch_all(MYSQLI_ASSOC);
foreach ($arretsResult as $row) {
  if ($row['lat'] === null || $row['lng'] === null) {
    continue;
  }
  $aid = (int) $row['id'];
  $props = arret_row_to_array($row);
  unset($props['lat'], $props['lng'], $props['deleted']);
  $props['attribution'] = $ATTRIBUTION;
  $props['code_sncf'] = $refsByArret[$aid]['sncf'] ?? null;
  $props['code_osm'] = $refsByArret[$aid]['osm'] ?? null;
  $props['lignes'] = $lignesParArret[$aid] ?? [];
  $arretsGeojson['features'][] = [
    'type' => 'Feature',
    'properties' => $props,
    'geometry' => [
      'type' => 'Point',
      'coordinates' => [round((float) $row['lng'], 6), round((float) $row['lat'], 6)],
    ],
  ];
}

// Save to file
$file = vg_data_path(OPEN_DATA_DIR . '/falaises.geojson');
file_put_contents($file, json_encode($geojson, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

// Save the merged details collection
$details_export = vg_data_path(OPEN_DATA_DIR . '/falaises-details.geojson');
file_put_contents($details_export, json_encode($detailsGeojson, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

// Save the bike itineraries collection (GPX tracks merged into one GeoJSON)
$itineraires_export = vg_data_path(OPEN_DATA_DIR . '/itineraires-velo.geojson');
file_put_contents($itineraires_export, json_encode($itinerairesGeojson, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

// Save the on-foot itineraries collection (only accesses with a GPX track)
$itineraires_pied_export = vg_data_path(OPEN_DATA_DIR . '/itineraires-pied.geojson');
file_put_contents($itineraires_pied_export, json_encode($itinerairesPiedGeojson, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

// Save the unified arrêts collection (remplace l'ancien export gares.geojson)
$arrets_export = vg_data_path(OPEN_DATA_DIR . '/arrets.geojson');
file_put_contents($arrets_export, json_encode($arretsGeojson, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

// Save the transport lines collection (géométrie + arrêts desservis)
$lignes_export = vg_data_path(OPEN_DATA_DIR . '/lignes.geojson');
file_put_contents($lignes_export, json_encode($lignesGeojson, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

// Export complet : fusionne les collections en une seule, en taguant
// chaque feature d'un `vg_type` pour pouvoir les re-filtrer (les géométries sont
// mélangées : Point pour les falaises, LineString pour les itinéraires vélo et à pied, types
// variés pour les détails). Les FeatureCollection sources restent disponibles
// séparément pour les clients qui ne veulent qu'une couche.
$completGeojson = [
  'type' => 'FeatureCollection',
  'license' => 'CC BY-SA 4.0 et ODbL 1.0',
  'license_note' => 'Le contenu éditorial (descriptions, remarques) est sous CC BY-SA 4.0 ; la base de données (faits : coordonnées, distances, dénivelés, gares) est sous ODbL 1.0. Attribution : © velogrimpe.fr et contributeurs.',
  'license_url_cc' => 'https://creativecommons.org/licenses/by-sa/4.0/',
  'license_url_odbl' => 'https://opendatacommons.org/licenses/odbl/1-0/',
  'attribution' => '© velogrimpe.fr et contributeurs',
  'features' => [],
];
$sources = [
  'falaise' => $geojson['features'],
  'itineraire_velo' => $itinerairesGeojson['features'],
  'itineraire_pied' => $itinerairesPiedGeojson['features'],
  'arret' => $arretsGeojson['features'],
  'ligne' => $lignesGeojson['features'],
  'detail' => $detailsGeojson['features'],
];
foreach ($sources as $vgType => $features) {
  foreach ($features as $feature) {
    $feature['properties']['vg_type'] = $vgType;
    $completGeojson['features'][] = $feature;
  }
}
$complet_export = vg_data_path(OPEN_DATA_DIR . '/complet.geojson');
file_put_contents($complet_export, json_encode($completGeojson, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

// Respond with success
http_response_code(200);
echo json_encode([
  'status' => 'success',
  'message' => 'Open data exported successfully',
  'falaises' => count($geojson['features']),
  'itineraires_velo' => count($itinerairesGeojson['features']),
  'itineraires_velo_sans_gpx' => count($gpxSansTrace),
  'itineraires_velo_sans_gpx_details' => $gpxSansTrace,
  'itineraires_pied' => count($itinerairesPiedGeojson['features']),
  'arrets' => count($arretsGeojson['features']),
  'lignes' => count($lignesGeojson['features']),
  'details' => count($detailsGeojson['features']),
  'complet' => count($completGeojson['features']),
]);