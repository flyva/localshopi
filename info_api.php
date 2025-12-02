<?php
// =========================================================================
// == SCRIPT D'AUTHENTIFICATION SHOPIFY OAUTH 2.0 (TOUT-EN-UN) ==
// =========================================================================

// Démarrez la session pour stocker/récupérer le jeton 'state'
if (session_status() == PHP_SESSION_NONE) {
  session_start();
}

// --- CONFIGURATION À REMPLACER ---
$shopify_api_key = 'c3c5725810879e63d1e4914dad6b893b';
$shopify_secret = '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';
// L'URL de redirection DOIT pointer vers ce même fichier
$redirect_uri = 'https://www.crea-dame.fr/shopify_auth.php';
$scopes = 'read_products,write_products'; // Permissions requises


// --- Fonction de Vérification HMAC (Sécurité Cruciale) ---
/**
 * Vérifie l'intégrité des paramètres de l'URL renvoyés par Shopify.
 * @param array $params Les paramètres de l'URL ($_GET).
 * @param string $secret Votre clé secrète API.
 * @return bool Vrai si l'HMAC est valide.
 */
function verify_shopify_hmac(array $params, string $secret): bool {
  if (!isset($params['hmac'])) {
    return false;
  }

  $hmac = $params['hmac'];
  $data = [];

  // Trier et formater les paramètres (sauf hmac et signature)
  foreach ($params as $key => $value) {
    if (!in_array($key, ['hmac', 'signature'])) {
      $data[$key] = $value;
    }
  }

  // Shopify exige que les paramètres soient triés par ordre alphabétique
  ksort($data);

  // Construire la chaîne de données
  $querystring = http_build_query($data);

  // Calculer le HMAC localement
  $calculated_hmac = hash_hmac('sha256', $querystring, $secret);

  // Comparer le HMAC calculé avec celui reçu
  return hash_equals($hmac, $calculated_hmac);
}


// --- Récupération des paramètres ---
$params = $_GET;
$shop_domain = isset($params['shop']) ? $params['shop'] : '';
$code = isset($params['code']) ? $params['code'] : '';
$received_state = isset($params['state']) ? $params['state'] : '';
$stored_state = isset($_SESSION['shopify_oauth_state']) ? $_SESSION['shopify_oauth_state'] : null;


// =========================================================================
// == A. ÉTAPE DE RAPPEL (CALLBACK) : Le code d'autorisation est présent ==
// =========================================================================
if (!empty($code)) {

  // --- 1. Vérification de la Sécurité (State et HMAC) ---

  // Vérification du State (Anti-CSRF)
  if (empty($received_state) || $received_state !== $stored_state) {
    die("❌ Erreur de sécurité : Jeton 'state' invalide ou manquant. Installation interrompue.");
  }
  // Vérification du HMAC (Intégrité des données)
  if (!verify_shopify_hmac($params, $shopify_secret)) {
    die("❌ Erreur de sécurité : HMAC invalide. La requête n'est pas fiable.");
  }

  // Sécurité : Supprimez le jeton de la session après vérification
  unset($_SESSION['shopify_oauth_state']);

  // Validation
  if (empty($shop_domain)) {
    die("Paramètre 'shop' manquant.");
  }


  // --- 2. Échange du Code contre le Jeton d'Accès (Access Token) ---
  $data = [
    'client_id' => $shopify_api_key,
    'client_secret' => $shopify_secret,
    'code' => $code
  ];

  $token_url = "https://{$shop_domain}/admin/oauth/access_token";

  // Initialisation de cURL pour la requête POST serveur-à-serveur
  $ch = curl_init();
  curl_setopt($ch, CURLOPT_URL, $token_url);
  curl_setopt($ch, CURLOPT_POST, 1);
  curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
  curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

  $response = curl_exec($ch);
  $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);


  // --- 3. Traitement de la Réponse et Stockage ---
  if ($http_code == 200) {
    $response_data = json_decode($response, true);
    $access_token = $response_data['access_token'];

    echo "<h1>✅ Installation et Authentification Réussies ! 🎉</h1>";
    echo "<p>Boutique : <strong>{$shop_domain}</strong></p>";
    echo "<p>Jeton d'Accès Permanent (à stocker) : <strong>{$access_token}</strong></p>";

    // => Ici, implémentez le stockage sécurisé dans votre base de données.


  } else {
    echo "<h1>❌ Échec de l'échange de jeton.</h1>";
    echo "<p>Code de statut HTTP: {$http_code}</p>";
    echo "<p>Réponse de Shopify: {$response}</p>";
  }

// =========================================================================
// == B. ÉTAPE D'INSTALLATION : Le code d'autorisation est manquant (Initialisation) ==
// =========================================================================
} else {

  if (empty($shop_domain)) {
    die("Veuillez fournir le nom de la boutique (ex: `?shop=votreboutique.myshopify.com`).");
  }

  // --- 1. Génération et Stockage du Jeton 'state' (Anti-CSRF) ---
  $state_token = bin2hex(random_bytes(10));
  $_SESSION['shopify_oauth_state'] = $state_token;

  // --- 2. Construction de l'URL d'Autorisation Shopify ---
  $query = http_build_query([
    'client_id' => $shopify_api_key,
    'scope' => $scopes,
    'redirect_uri' => $redirect_uri,
    'state' => $state_token
  ]);

  $auth_url = "https://{$shop_domain}/admin/oauth/authorize?{$query}";

  // --- 3. Redirection vers Shopify ---
  // Cette redirection envoie le marchand vers l'écran de consentement Shopify.
  header("Location: " . $auth_url);
  exit;
}
$jetton = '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';
?>
