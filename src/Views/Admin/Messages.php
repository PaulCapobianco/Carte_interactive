<?php
declare(strict_types=1);

/**
 * Vue admin « Messagerie interne ».
 *
 * Variables attendues :
 * - string $base
 * - array  $messages
 * - int    $messageCount
 * - int    $unreadCount
 * - array  $replies
 * - string $flash
 */

$title     = 'Messagerie interne';
$styles    = ['admin-messages.css'];
$bodyClass = 'page-admin-messages';

ob_start();
?>
<main class="page">
  <div class="card message-overview">
    <h2>Messages récents</h2>
    <p class="hint">Prévisualise les requêtes envoyées par les utilisateurs et traite-les depuis ici.</p>

    <div class="message-summary">
      <div>
        <strong><?= isset($messageCount) ? (int)$messageCount : 0 ?></strong>
        <p>Total</p>
      </div>
      <div>
        <strong><?= isset($unreadCount) ? (int)$unreadCount : 0 ?></strong>
        <p>Non lus</p>
      </div>
    </div>
  </div>

  <div class="card message-list-card">
    <header class="list-header">
      <h2>Messages reçus</h2>
      <form method="get" class="admin-date-filter" action="<?= htmlspecialchars($base) ?>/index.php">
        <input type="hidden" name="route" value="/admin/messages">
        <input type="hidden" name="filter" value="<?= htmlspecialchars($filter) ?>">
        <label>
          Du
          <input type="date" name="start_date" value="<?= htmlspecialchars($filterStart ?? '') ?>">
        </label>
        <label>
          Au
          <input type="date" name="end_date" value="<?= htmlspecialchars($filterEnd ?? '') ?>">
        </label>
        <button class="btn secondary small" type="submit">Filtrer</button>
      </form>
    </header>

    <?php if (!empty($flash)): ?>
      <div class="alert alert-ok">
        <?= htmlspecialchars($flash) ?>
      </div>
    <?php endif; ?>

    <?php if (empty($messages)): ?>
      <p class="hint">Aucun message reçu pour le moment.</p>
    <?php else: ?>
      <div class="message-table">
        <?php foreach ($messages as $message): ?>
          <article class="message-row">
            <?php $senderName = htmlspecialchars($message['sender_name'] ?? 'Utilisateur'); ?>
            <?php $contextLabel = $message['context'] ?? ''; ?>
            <div class="message-meta">
              <span class="message-sender"><?= $senderName ?></span>
              <span class="message-subject">
                <?= htmlspecialchars($message['subject'] ?? 'Sans objet') ?>
              </span>
              <?php if ($contextLabel !== '' && $contextLabel !== 'user-messages'): ?>
                <span class="message-context">
                  <?= htmlspecialchars($contextLabel) ?>
                </span>
              <?php endif; ?>
              <span class="message-timestamp">
                <?= htmlspecialchars($message['created_at'] ?? '') ?>
              </span>
            </div>

            <p class="message-body">
              <?= nl2br(htmlspecialchars($message['body'] ?? '')) ?>
            </p>

            <?php
              $messageReplies = $replies[$message['message_id']] ?? [];
            ?>
            <?php if ($messageReplies): ?>
              <div class="message-replies">
                <?php foreach ($messageReplies as $reply): ?>
                  <?php
                    $adminId = isset($reply['admin_id']) ? (int)$reply['admin_id'] : 0;
                    $isAdminReply = $adminId > 0;
                    $senderLabel = $isAdminReply
                      ? trim(($reply['admin_name'] ?? 'Admin') . ' (admin)')
                      : 'Utilisateur ' . ($message['sender_name'] ?? 'invité');
                  ?>
                  <div class="message-reply <?= $isAdminReply ? 'reply-admin' : 'reply-user' ?>">
                    <header>
                      <span><?= htmlspecialchars($senderLabel) ?></span>
                      <small><?= htmlspecialchars($reply['created_at'] ?? '') ?></small>
                    </header>
                    <p><?= nl2br(htmlspecialchars($reply['body'] ?? '')) ?></p>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>

            <form method="post" class="message-delete-form">
              <input type="hidden" name="message_id" value="<?= (int)($message['message_id'] ?? 0) ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="filter" value="<?= htmlspecialchars($filter) ?>">
              <input type="hidden" name="start_date" value="<?= htmlspecialchars($filterStart ?? '') ?>">
              <input type="hidden" name="end_date" value="<?= htmlspecialchars($filterEnd ?? '') ?>">
              <button
                class="btn secondary small"
                type="submit"
                onclick="return confirm('Supprimer cette conversation ?');"
              >
                Supprimer la conversation
              </button>
            </form>

            <form method="post" class="message-reply-form">
              <input type="hidden" name="message_id" value="<?= (int)($message['message_id'] ?? 0) ?>">
              <input type="hidden" name="filter" value="<?= htmlspecialchars($filter) ?>">
              <input type="hidden" name="start_date" value="<?= htmlspecialchars($filterStart ?? '') ?>">
              <input type="hidden" name="end_date" value="<?= htmlspecialchars($filterEnd ?? '') ?>">
              <textarea name="reply" rows="2" placeholder="Ta réponse..."></textarea>
              <div class="message-actions">
                <button class="btn small secondary" type="submit" name="action" value="mark_read">Marquer comme lu</button>
                <button class="btn" type="submit" name="action" value="reply">Répondre</button>
              </div>
            </form>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</main>
<?php
$content = ob_get_clean();
include dirname(__DIR__, 3) . '/includes/layout.php';
