<?php
declare(strict_types=1);

/**
 * Vue « Politique de confidentialité » intégrée au layout partagé.
 *
 * @var string $base
 */

$title     = 'Politique de confidentialité';
$heroTitle = 'Politique de confidentialité';
$styles    = ['privacy-policy.css'];
$bodyClass = 'page-privacy';

ob_start();
?>
<main class="main">
  <section class="card privacy-card">
    <h1 style="margin-top:0;">Politique de confidentialité</h1>
    <p class="muted">Dernière mise à jour : <?= date('d/m/Y') ?></p>

    <h2>1. Responsable de traitement</h2>
    <p><strong>M'Road Experiences</strong>, 30 Av. Henri Malacrida Bâtiment D, 13100 Aix-en-Provence.</p>

    <h2>2. Données collectées</h2>
    <p>
      Données strictement nécessaires : informations d’authentification, journaux techniques, données métiers saisies via les formulaires.
    </p>

    <h2>3. Finalités et base légale</h2>
    <ul>
      <li>Fourniture du service et sécurité (intérêt légitime / obligation légale).</li>
      <li>Aucun suivi publicitaire, aucun cookie analytique.</li>
    </ul>

    <h2 id="cookies">4. Cookies</h2>
    <p>
      Seul un cookie de session (HttpOnly/Secure/SameSite=Strict) est utilisé pour sécuriser la navigation authentifiée.
    </p>

    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>Nom</th>
            <th>Type</th>
            <th>Finalité</th>
            <th>Durée</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td><code>mroad_sess</code></td>
          <td>Cookie de session (HttpOnly, Secure, SameSite=Strict)</td>
          <td>Maintient d’une session sécurisée</td>
          <td>Durée de session (fermeture du navigateur)</td>
        </tr>
      </tbody>
    </table>
    </div>

    <h2>5. Durée de conservation</h2>
    <p>Sessions actives le temps d’utilisation, journaux archivés selon les besoins légaux.</p>

    <h2>6. Vos droits</h2>
    <p>
      Accès, rectification, effacement, limitation, opposition, portabilité (RGPD).<br>
      Contact : <a href="mailto:paul.capobianco13@gmail.com">paul.capobianco13@gmail.com</a>.
    </p>

    <h2>7. Sécurité</h2>
    <p>CSP, cookies sécurisés, protections CSRF/XSS, contrôle d’accès, journalisation et monitoring.</p>
  </section>
</main>
<?php
$content = ob_get_clean();
include dirname(__DIR__, 2) . '/includes/layout.php';
