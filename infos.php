<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/vite.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/lib/schema.php';
?>
<!DOCTYPE html>
<html lang="fr" data-theme="velogrimpe">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description"
    content="Escalade en mobilité douce à vélo et en train. Histoire du projet, initiatives liées.">
  <meta property="og:locale" content="fr_FR">
  <meta property="og:title" content="Velogrimpe.fr - À propos">
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="Velogrimpe.fr">
  <meta property="og:url" content="https://velogrimpe.fr/">
  <meta property="og:image" content="https://velogrimpe.fr/images/mw/velogrimpe-social-60.webp">
  <meta property="og:description"
    content="Escalade en mobilité douce à vélo et en train. Histoire du projet, initiatives liées.">
  <meta name="twitter:image" content="https://velogrimpe.fr/images/mw/velogrimpe-social-60.webp">
  <meta name="twitter:title"
    content="<?= htmlspecialchars(mb_strtoupper($falaise_nom, 'UTF-8')) ?><?php if ($ville_id_get): ?> au départ de <?= htmlspecialchars($selected_ville_nom) ?><?php endif; ?> - Velogrimpe.fr">
  <meta name="twitter:description"
    content="Escalade en mobilité douce à vélo et en train. Histoire du projet, initiatives liées.">
  <title>À propos - Vélogrimpe.fr</title>
  <?php vite_css('main'); ?>
  <!-- Pageviews -->
  <script async defer src="/js/pv.js"></script>
  <link rel="stylesheet" href="/global.css" />

  <link rel="manifest" href="/site.webmanifest" />
  <?php
  vg_jsonld(
    vg_organization(),
    [
      '@type' => 'AboutPage',
      'name' => 'À propos - Vélogrimpe.fr',
      'description' => 'Escalade en mobilité douce à vélo et en train. Histoire du projet, initiatives liées.',
      'url' => VG_BASE . '/infos.php',
      'isPartOf' => ['@id' => VG_BASE . '/#website'],
    ],
    vg_breadcrumb([
      ['name' => 'Accueil', 'url' => '/'],
      ['name' => 'À propos', 'url' => '/infos.php'],
    ])
  );
  ?>
</head>

<body class="min-h-screen">
  <?php include "./components/header.php"; ?>
  <div class="hero min-h-100 bg-top" style="background-image: url(/images/mw/032-chaussons-10.webp);">
    <div class="hero-overlay bg-slate-600/70"></div>
    <div class="hero-content text-center text-base-100">
      <div class="max-w-md">
        <h1 class="text-5xl font-bold">À propos</h1>
      </div>
    </div>
  </div>
  <div class="max-w-(--breakpoint-lg) mx-auto prose p-4">
    <p>"Tiens, c'est quoi les falaises les plus accessibles en train+vélo depuis Lyon ?".</p>
    <p>C'est par cette question que Florent a commencé le projet vélogrimpe, en mai 2024. D'un document Word perso à un
      PDF en libre accès, nous voici maintenant avec un site web dont le but est de donner envie de réaliser des sorties
      vélogrimpe, et de faciliter leur organisation.</p>
    <p>Seul au départ, Florent a bénéficié de l'appui de son frère Sylvain pour la mise en place du site web, et c'est
      rapidement <a target="_blank" href="https://github.com/ycouble">Yoann</a> qui a pris en charge tout le
      développement technique.</p>
    <p>Ce projet est réalisé bénévolement, et les informations de ce site ont vocation à rester en libre accès, de même
      que le code, open-source et mis à disposition <a target="_blank"
        href="https://github.com/velogrimpe/velogrimpe.fr">sur Github</a>.</p>
    <p>Bon train, bon vélo, bonne grimpe !</p>
    <a target="_blank" href="mailto:contact@velogrimpe.fr">contact@velogrimpe.fr</a>
    <h2 id="links">LIENS</h2>
    <p> Pour sa campagne « changer d’approche », <a target="_blank" href="https://www.mountainwilderness.fr/">Mountain
        Wilderness</a> (association indépendante qui agit pour défendre et valoriser la spécificité, la beauté et la
      richesse des espaces montagnards) a lancé <a target="_blank" href="https://www.changerdapproche.org/">un site</a>
      sur lequel on trouve tout un tas de ressources pour pratiquer diverses activités montagnardes en utilisant des
      modes de transport alternatifs à la voiture individuelle. </p>
    <p>
      <a target="_blank" href="https://www.camptocamp.org/">Camptocamp</a> a mis en place un portail <a target="_blank"
        href="https://www.camptocamp.org/articles/219827/fr/le-portail-changer-d-approche">changer d'approche</a>. Un
      moteur de recherche permet de trouver des idées de sorties sans voiture (escalade, alpi, ski,…), et on peut y lire
      des retours d’expérience.
    </p>
    <p>
      <a target="_blank" href="https://www.slostr.com/">Slostr</a> : un super site pour découvrir et partager des
      aventures "slow travel" (vélo-grimpe, vélo surf, ...). Tout se fait depuis une carte interactive super bien
      réalisée, il existe une appli du même nom, allez voir !
    </p>
    <p>
      <a target="_blank" href="https://ecopointclimbing.com/">Ecopoint climbing</a> : vous connaissez le redpoint, qui
      consiste à enchaîner une voie ? Et bien l'ecopoint c'est pareil, mais avec le challenge supplémentaire de ne pas
      utiliser la voiture pour aller grimper ;)
    </p>
    <p>
      <a target="_blank" href="https://naturesansvoiture.wordpress.com/">Nature sans voiture</a> : site web donnant
      beaucoup d'idées de sorties au départ de Lyon (promenades, randos, raquettes, ski,…).
    </p>
    <p>
      <a target="_blank" href="https://www.clubalpinlyon.fr/article/sorties-sans-voiture-trouvez-d-1549.html">Le CAF de
        Lyon</a> répertorie aussi des idées de sorties sans voiture, avec parfois des retours d’expérience. Pour
      l’escalade en particulier, ils ont créé un tableau indiquant plusieurs idées de sorties vélogrimpe.
    </p>
    <p>
      <a target="_blank" href="https://drive.google.com/file/d/1WKxSW0yHQhTRuEIULyr643ASwUbax5DY/view">Un topo des
        grandes voies accessibles depuis Grenoble</a> en mobilités douces (de D+ à ED-).
    </p>
    <p>
      <a target="_blank" href="https://lesboucsentrain.com/">Les Boucs en Train</a>, une communauté de passionnés de
      montagne, de randos, de nature, d’aventure et de découvertes…en favorisant une mobilité douce.
    </p>
    <p>
      <a target="_blank" href="https://www.uncolouunpic.com/">Un col ou un pic</a>, pour un encadrement de sorties
      vélogrimpe autour de Lyon par un moniteur d'escalade, sur un ou plusieurs jours.
    </p>
    <p> L'association <a target="_blank" href="http://alpes-la.org/">Alpes-là!</a> qui propose des sorties sans voiture
      (plutôt pour étudiants) et a écrit un livre : <a target="_blank" href="http://rando-sans-voiture.fr/">50
        randonnées sans voiture en Isère</a>. </p>
    <p>
      <a target="_blank" href="https://www.hometosummit.fr/">Home to Summit</a> : Une carte interactive permettant de
      voir les topos d'escalade (grande voies), d'alpinisme et de ski de randonnée de Camp2Camp accessibles en vélo +
      train. Initialement centré sur Grenoble, le projet s'étend petit à petit au quart Sud-Est de la France.
    </p>
    <h2 id="thanks">REMERCIEMENTS</h2>
    <p> Merci à tous les contributeurs ! Louenn, Zoé, Denise, Alan, Bastien, Clément, Guillaume, Fanny... Merci à
      Mélanie pour son logo, Natacha pour affiche ! Et puis merci à tous les partenaires de sorties vélogrimpe, et à
      tous ceux dont l'enthousiasme donne la motivation de développer ce projet ! </p>

    <h2 id="licence">LICENCE</h2>
    <?php include $_SERVER['DOCUMENT_ROOT'] . "/components/licence-notice.php"; ?>

    <h2 id="opendata">DONNÉES</h2>

    Les données des falaises, des itinéraires et les détails agrégés sont accessibles via les liens ci-dessous. Les
    exports sont quotidiens et faits au cours de la nuit.
    <ul>
      <li><a target="_blank" href="/open-data/falaises.geojson">Données falaises (GeoJSON)</a></li>
      <li><a target="_blank" href="/open-data/itineraires-velo.geojson">Itinéraires vélo, tracés complets
          (GeoJSON)</a></li>
      <li><a target="_blank" href="/open-data/itineraires-pied.geojson">Itinéraires à pied, tracés complets
          (GeoJSON)</a></li>
      <li><a target="_blank" href="/open-data/arrets.geojson">Arrêts (gares TER/TGV, bus, tram, téléphérique)
          (GeoJSON)</a></li>
      <li><a target="_blank" href="/open-data/lignes.geojson">Lignes de bus / BTT, tracés et arrêts desservis
          (GeoJSON)</a></li>
      <li><a target="_blank" href="/open-data/falaises-details.geojson">Détails agrégés de toutes les falaises
          (GeoJSON)</a></li>
      <li><a target="_blank" href="/open-data/complet.geojson">Export complet : falaises, itinéraires, arrêts, lignes et
          détails réunis (GeoJSON)</a></li>
    </ul>
    Dans le dernier export (complet), chaque objet est typé par sa propriété chaque entité porte une propriété
    <code>vg_type</code>.

    <p>Si vous réutilisez ces données sur une carte, voir ci-dessous.</p>

    <details>
      <summary>Leaflet</summary>
      <pre><code>fetch('https://velogrimpe.fr/open-data/falaises.geojson')
  .then(r =&gt; r.json())
  .then(data =&gt; L.geoJSON(data, {
    attribution: '&lt;a href="https://velogrimpe.fr"&gt;© velogrimpe.fr&lt;/a&gt; — CC BY-SA / ODbL'
  }).addTo(map));</code></pre>
    </details>

    <details>
      <summary>MapLibre GL / Mapbox GL</summary>
      <pre><code>map.addSource('velogrimpe', {
  type: 'geojson',
  data: 'https://velogrimpe.fr/open-data/falaises.geojson',
  attribution: '&lt;a href="https://velogrimpe.fr"&gt;© velogrimpe.fr&lt;/a&gt; — CC BY-SA / ODbL'
});
</code></pre>
    </details>

    <details>
      <summary>uMap</summary>
      <p>Lors de l'ajout d'une couche distante pointant vers l'URL ci-dessus,
        renseignez le champ <em>« Crédits / attribution »</em> de la couche
        (uMap ne lit pas l'attribution du fichier). Chaque entité porte aussi
        une propriété <code>attribution</code> affichable dans les popups.</p>
    </details>

  </div>
  <?php include "./components/footer.php"; ?>
</body>

</html>