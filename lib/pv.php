<?php

function sendEvent($pageUrl, $userId, $source, $event = "pageviews", $userAgent = null)
{
  $host = "couble.eu";
  $path = "/api/event";

  // Domaine d'entrée réel du visiteur (velogrimpe.fr vs vélogrimpe.fr, ce
  // dernier remonté en punycode xn--vlogrimpe-b4a.fr), pour les distinguer dans
  // l'analytics — même logique que pv.js (strip du www.). Fallback velogrimpe.fr
  // hors contexte HTTP (ex. cron, où $_SERVER['HTTP_HOST'] n'existe pas).
  $domain = preg_replace('/^www\./', '', $_SERVER['HTTP_HOST'] ?? 'velogrimpe.fr');

  $payload = json_encode([
    "d" => $domain,
    "e" => $event,
    "p" => $pageUrl,
    "u" => $userId,
    "s" => $source,
  ]);

  // User-Agent du visiteur à forwarder au service analytics (sinon le service
  // ne voit que la requête serveur-à-serveur, sans browser/OS). On retire tout
  // CR/LF pour empêcher une injection de header dans la requête forgée.
  $uaHeader = "";
  if ($userAgent) {
    $ua = str_replace(["\r", "\n"], "", $userAgent);
    $uaHeader = "User-Agent: $ua\r\n";
  }

  // On ouvre la connexion, on pousse la requête, puis on attend (au plus 1s)
  // la ligne de statut avant de couper. Ne pas fermer juste après fwrite : le
  // reverse proxy (Caddy) annule la requête vers l'API quand le client part
  // avant la réponse, et l'événement est alors perdu sans aucune erreur (vu le
  // 9/12/2026, après la migration de couble.eu). La réponse est quasi immédiate
  // (~50 ms) ; les timeouts (connexion 1s, lecture 1s) bornent le pire cas, et
  // un échec est loggé dans le error_log PHP au lieu d'être silencieux.
  $fp = @fsockopen("ssl://" . $host, 443, $errno, $errstr, 1);
  if (!$fp) {
    error_log("sendEvent: connexion à $host impossible ($errno $errstr)");
    return;
  }
  $request = "POST $path HTTP/1.1\r\n"
    . "Host: $host\r\n"
    . $uaHeader
    . "Content-Type: application/json\r\n"
    . "Content-Length: " . strlen($payload) . "\r\n"
    . "Connection: Close\r\n"
    . "\r\n"
    . $payload;
  stream_set_timeout($fp, 1);
  fwrite($fp, $request);
  $status = fgets($fp);
  fclose($fp);
  if ($status === false || !preg_match('#^HTTP/\S+ 2\d\d#', $status)) {
    error_log("sendEvent: réponse inattendue de $host pour '$event' : " . trim((string) $status));
  }
}