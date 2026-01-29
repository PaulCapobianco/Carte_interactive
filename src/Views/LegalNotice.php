<?php
declare(strict_types=1);

/**
 * Vue « Mentions légales » générée avec le layout global.
 *
 * @var string $base
 */

$title     = 'Mentions légales';
$styles    = ['legal-notice.css'];
$heroTitle = 'Mentions légales';
$bodyClass = 'page-legal';

ob_start();
?>
<main class="main">
  <section class="card card-legal">
    <h1 style="margin-top:0;">Mentions légales</h1>
    <p class="muted">Dernière mise à jour : <?= date('d/m/Y') ?></p>

    <h2>Éditeur du site</h2>
    <p>
      <strong>M'Road Experiences</strong><br>
      30 Av. Henri Malacrida Bâtiment D, 13100 Aix-en-Provence<br>
      Tél. : 04 84 49 25 10<br>
      E-mail :
      <a href="mailto:paul.capobianco13@gmail.com">
        paul.capobianco13@gmail.com
      </a>
    </p>

    <h2>Hébergement</h2>
    <p>Hébergement assuré par le prestataire référencé dans votre contrat d’hébergement.</p>

    <h2>Directeur/trice de la publication</h2>
    <p>M’Road Experiences assure la direction de la publication de ce site.</p>

    <h2>Propriété intellectuelle</h2>
    <p>
      Tous les contenus (textes, images, logos, codes, graphiques…) sont protégés par les droits d’auteur.
      Toute reproduction sans autorisation préalable est interdite.
    </p>

    <h2>Responsabilité</h2>
    <p>
      Nous mettons tout en œuvre pour garantir l’exactitude des informations. Toutefois,
      nous déclinons toute responsabilité en cas d’erreurs, d’omissions ou d’interruptions du service.
    </p>

    <h2>Données personnelles</h2>
    <p>
      Consultez notre
      <a href="<?= htmlspecialchars($base) ?>/index.php?route=/privacy-policy">Politique de confidentialité</a>
      pour plus d’informations.
    </p>
  </section>
</main>
<?php
$content = ob_get_clean();
include dirname(__DIR__, 2) . '/includes/layout.php';
