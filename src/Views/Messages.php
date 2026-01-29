<?php
declare(strict_types=1);

/**
 * Vue de la messagerie de l’utilisateur.
 *
 * Variables attendues :
 * - string $base
 * - string $userName
 * - array  $messages
 * - array  $replies
 * - string $flash
 */

$title     = 'Messagerie';
$styles    = ['messages.css'];
$bodyClass = 'page-messages';

ob_start();
?>
<main class="page messages-page">
  <section class="card message-card">
    <?php if (!empty($flash)): ?>
      <div class="alert alert-ok">
        <?= htmlspecialchars($flash) ?>
      </div>
    <?php endif; ?>

    <h1>Messagerie</h1>
    <p class="hint">Suivi de tes échanges avec l’équipe M’Road.</p>

      <form method="post" action="<?= htmlspecialchars($base) ?>/index.php?route=/messages" class="stacked-form">
        <label>
          Nom complet
          <input type="text" value="<?= htmlspecialchars($userName ?? '') ?>" readonly>
        </label>

      <label>
        Objet
        <select name="subject" required>
          <option value="changement">Demande de changement</option>
          <option value="remarque">Remarque</option>
          <option value="bug">Signalement</option>
        </select>
      </label>

      <label>
        Message
        <textarea
          name="message"
          rows="4"
          placeholder="Explique ta demande..."
          required
        ></textarea>
      </label>

      <div class="form-actions">
        <button class="btn" type="submit">Envoyer</button>
      </div>
        </form>
      </section>

  <section class="card messages-list">
    <h2>Historique</h2>
    <form method="get" class="messages-filter" action="<?= htmlspecialchars($base) ?>/index.php">
      <input type="hidden" name="route" value="/messages">
      <label>
        Du
        <input type="date" name="start_date" value="<?= htmlspecialchars($filterStart ?? '') ?>">
      </label>
      <label>
        Au
        <input type="date" name="end_date" value="<?= htmlspecialchars($filterEnd ?? '') ?>">
      </label>
      <div class="form-actions">
        <button class="btn secondary small" type="submit">Filtrer</button>
      </div>
    </form>

    <?php if (empty($messages)): ?>
      <p class="hint">Aucun message pour la période sélectionnée.</p>
    <?php else: ?>
      <?php foreach ($messages as $message): ?>
        <article class="message-entry">
          <header>
            <div>
              <strong><?= htmlspecialchars($message['subject'] ?? 'Sans objet') ?></strong>
              <div class="message-sender">
                <?= htmlspecialchars(($message['sender_name'] ?? $userName ?? 'Utilisateur')) ?>
              </div>
              <span class="message-meta">
                <?= htmlspecialchars((string)($message['created_at'] ?? '')) ?>
              </span>
            </div>
            <span class="message-status">
              <?php
                $statusLabel = 'Sans statut';
                if (isset($message['status']) && $message['status'] === 'archived') {
                  $statusLabel = 'Archivée';
                } elseif (isset($message['viewer_read']) && (int)$message['viewer_read'] === 1) {
                  $statusLabel = 'Lu';
                } elseif (isset($message['status']) && $message['status'] === 'new') {
                  $statusLabel = 'Nouveau';
                }
              ?>
              <?= htmlspecialchars($statusLabel) ?>
            </span>
          </header>

          <p><?= nl2br(htmlspecialchars($message['body'] ?? '')) ?></p>

          <?php $messageReplies = $replies[$message['message_id']] ?? []; ?>
          <?php if ($messageReplies): ?>
            <div class="replies">
              <?php foreach ($messageReplies as $reply): ?>
                <?php
                  $adminId = isset($reply['admin_id']) ? (int)$reply['admin_id'] : 0;
                  $isAdminReply = $adminId > 0;
                  $senderName = $message['sender_name'] ?? $userName ?? 'Utilisateur';
                  $replyLabel = $isAdminReply ? 'Réponse admin' : 'Réponse de ' . $senderName;
                ?>
                <article class="reply <?= $isAdminReply ? 'reply-admin' : 'reply-user' ?>">
                  <header>
                    <strong><?= htmlspecialchars($replyLabel) ?></strong>
                    <span><?= htmlspecialchars((string)($reply['created_at'] ?? '')) ?></span>
                  </header>
                  <p><?= nl2br(htmlspecialchars($reply['body'] ?? '')) ?></p>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <form method="post" class="message-entry__mark">
            <input type="hidden" name="message_id" value="<?= (int)($message['message_id'] ?? 0) ?>">
            <button class="btn secondary small" type="submit" name="mark_read" value="1">
              Marquer comme lu
            </button>
          </form>

          <form method="post" class="stacked-form message-followup">
            <input type="hidden" name="message_id" value="<?= (int)($message['message_id'] ?? 0) ?>">
            <label>
              <span class="label-text">Répondre à cette conversation</span>
              <textarea
                name="message"
                rows="3"
                placeholder="Ajoute une précision ou réponds à l’équipe..."
                required
              ></textarea>
            </label>
            <div class="form-actions">
              <button class="btn small" type="submit">Envoyer une réponse</button>
            </div>
          </form>
        </article>
      <?php endforeach; ?>
    <?php endif; ?>
  </section>
</main>
<?php
$content = ob_get_clean();
include dirname(__DIR__, 2) . '/includes/layout.php';
