<?php
/** Comments panel for a document or process page.
 * @var array $user  @var array $threads (load_threads)  @var array $mentionable (item_people)  @var int $itemId  @var bool $commentsOpen */
$cform = function (string $act, array $extra = [], string $text = '', string $label = 'Post comment') use ($itemId) { ?>
  <form method="post" class="comment-form">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="id" value="<?= $itemId ?>"><input type="hidden" name="action" value="<?= $act ?>">
    <?php foreach ($extra as $k => $v): ?><input type="hidden" name="<?= h($k) ?>" value="<?= h($v) ?>"><?php endforeach ?>
    <textarea class="form-input" name="body" rows="2" maxlength="<?= COMMENT_MAX ?>" required aria-label="Comment" data-mention-box><?= h($text) ?></textarea>
    <button class="btn inline sm" type="submit"><?= h($label) ?></button>
  </form>
<?php };
$me = (int) $user['id'];
// Comment text, safe for HTML, with "@Full Name" of a real person in bold.
$names = implode('|', array_map(fn($p) => preg_quote(h($p['first_name'] . ' ' . $p['last_name']), '/'), $mentionable));
$show = fn(string $b) => $names === '' ? nl2br(h($b)) : preg_replace("/@($names)/iu", '<b class="mention">@$1</b>', nl2br(h($b)));
?>
<div class="panel comments" id="comments" data-animate>
  <h2>Comments <span class="muted">· <?= array_sum(array_map('count', $threads)) ?></span></h2>
  <p class="help">Seen by you, the owner, the admins and anyone you @mention. Type @ and a full name, or pick a name below.</p>
  <?php foreach ($threads as $root => $t): ?>
  <div class="thread">
    <?php foreach ($t as $c): ?>
    <div class="comment<?= $c['parent_id'] ? ' reply' : '' ?>">
      <span class="avatar sm" aria-hidden="true"><?= h(mb_strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(explode(' ', $c['who']), 0, 2))))) ?></span>
      <div class="comment-main">
        <div class="muted"><b><?= h($c['who']) ?></b> · <?= h(substr($c['created_at'], 0, 16)) ?><?= $c['edited_at'] && !$c['deleted_at'] ? ' · edited' : '' ?></div>
        <?php if ($c['deleted_at']): ?><p class="muted"><i>Removed by an admin.</i></p>
        <?php else: ?><p><?= $show($c['body']) ?></p>
          <div class="comment-actions">
            <?php if ((int) $c['user_id'] === $me): ?><details><summary class="linkbtn">Edit</summary><?php $cform('comment_edit', ['comment_id' => $c['id']], $c['body'], 'Save') ?></details><?php endif ?>
            <?php if (is_admin($user)): ?><form method="post" onsubmit="return confirm('Remove this comment? It stays in the activity log.')">
              <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="id" value="<?= $itemId ?>"><input type="hidden" name="action" value="comment_remove"><input type="hidden" name="comment_id" value="<?= $c['id'] ?>">
              <button class="linkbtn" type="submit">Remove</button></form><?php endif ?>
          </div>
        <?php endif ?>
      </div>
    </div>
    <?php endforeach ?>
    <?php if ($commentsOpen): ?><details class="reply-box"><summary class="linkbtn">Reply</summary><?php $cform('comment', ['parent_id' => $root], '', 'Reply') ?></details><?php endif ?>
  </div>
  <?php endforeach; if (!$threads): ?><p class="muted">No comments yet.</p><?php endif ?>

  <?php if ($commentsOpen): ?>
    <?php $cform('comment') ?>
    <label class="form-label" for="mention-pick">Mention someone</label>
    <select class="form-input" id="mention-pick" data-mention-pick style="max-width:320px"><option value="">Pick a name…</option>
      <?php foreach ($mentionable as $p): if ((int) $p['id'] === $me) continue; ?><option><?= h($p['first_name'] . ' ' . $p['last_name']) ?></option><?php endforeach ?></select>
  <?php else: ?><p class="muted">Comments open once it is published.</p><?php endif ?>
</div>
