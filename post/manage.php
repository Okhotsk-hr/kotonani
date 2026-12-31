<?php
declare(strict_types=1);

session_start();

$userId = $_SESSION['user_id'] ?? null;
if (!is_string($userId)) {
  header('Location: ../login/login.php');
  exit;
}

require_once __DIR__ . '/../db/db.php';

$postTypes = [
  'done' => '今年何した',
  'plan' => '今年何する',
];
$postTables = [
  'done' => ['posts' => 'kotonani_post', 'categories' => 'kotonani_post_categories'],
  'plan' => ['posts' => 'kotonani_post27', 'categories' => 'kotonani_post27_categories'],
];
$message = '';
$messageRole = 'status';
if (!is_string($_SESSION['post_manage_csrf_token'] ?? null)) {
  $_SESSION['post_manage_csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $submittedToken = $_POST['csrf_token'] ?? null;
  $postId = filter_var($_POST['post_id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
  ]);
  $postType = $_POST['post_type'] ?? null;

  if (
    !is_string($submittedToken)
    || !hash_equals($_SESSION['post_manage_csrf_token'], $submittedToken)
  ) {
    http_response_code(403);
    $message = '操作を確認できませんでした。ページを再読み込みしてください。';
    $messageRole = 'alert';
  } elseif (
    ($_POST['action'] ?? null) !== 'delete'
    || $postId === false
    || !is_string($postType)
    || !isset($postTypes[$postType])
  ) {
    http_response_code(400);
    $message = '不正な操作です。';
    $messageRole = 'alert';
  } else {
    try {
      $tables = $postTables[$postType];
      $statement = getDbConnection()->prepare(
        "DELETE FROM {$tables['posts']} WHERE id = :id AND user_id = :user_id"
      );
      $statement->execute([
        'id' => $postId,
        'user_id' => $userId,
      ]);
      if ($statement->rowCount() === 0) {
        $message = '投稿が見つからないか、削除する権限がありません。';
        $messageRole = 'alert';
      } else {
        $_SESSION['post_manage_flash'] = '投稿を削除しました。';
        header('Location: manage.php');
        exit;
      }
    } catch (PDOException $exception) {
      error_log('Post deletion database error: ' . $exception->getMessage());
      http_response_code(500);
      $message = '投稿を削除できませんでした。DB設定を確認してください。';
      $messageRole = 'alert';
    }
  }
}

$flash = $_SESSION['post_manage_flash'] ?? null;
unset($_SESSION['post_manage_flash']);
if (is_string($flash)) {
  $message = $flash;
}

$posts = [];
$loadError = false;

try {
  $connection = getDbConnection();
  foreach ($postTables as $postType => $tables) {
    $statement = $connection->prepare(
      "SELECT posts.id, posts.body, posts.created_at,
          GROUP_CONCAT(categories.category ORDER BY categories.category SEPARATOR '|') AS categories
        FROM {$tables['posts']} AS posts
        LEFT JOIN {$tables['categories']} AS categories ON categories.post_id = posts.id
        WHERE posts.user_id = :user_id
        GROUP BY posts.id, posts.body, posts.created_at
        ORDER BY posts.created_at DESC, posts.id DESC"
    );
    $statement->execute(['user_id' => $userId]);
    foreach ($statement->fetchAll() as $post) {
      $post['post_type'] = $postType;
      $posts[] = $post;
    }
  }
  usort($posts, static function (array $first, array $second): int {
    return strcmp($second['created_at'], $first['created_at'])
      ?: ((int) $second['id'] <=> (int) $first['id'])
      ?: strcmp($first['post_type'], $second['post_type']);
  });
} catch (PDOException $exception) {
  error_log('User post list database error: ' . $exception->getMessage());
  http_response_code(500);
  $loadError = true;
}
?>
<!doctype html>
<html lang="ja">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>自分の投稿 | コトナニ</title>
  <link rel="stylesheet" href="../style.css">
</head>

<body>
  <main class="main login-page">
    <section class="section">
      <div class="section-heading">
        <h2>自分の投稿</h2>
      </div>
      <?php if ($message !== ''): ?>
        <p class="login-message" role="<?= htmlspecialchars($messageRole, ENT_QUOTES, 'UTF-8') ?>">
          <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
        </p>
      <?php endif; ?>
      <?php if ($loadError): ?>
        <p class="login-message" role="alert">投稿を読み込めませんでした。DB設定を確認してください。</p>
      <?php elseif ($posts === []): ?>
        <p class="login-message">投稿はまだありません。</p>
      <?php else: ?>
        <div class="post-list">
          <?php foreach ($posts as $post): ?>
            <article class="post-card">
              <span class="post-type-badge">
                <?= htmlspecialchars($postTypes[$post['post_type']], ENT_QUOTES, 'UTF-8') ?>
              </span>
              <?php if (is_string($post['categories'] ?? null) && $post['categories'] !== ''): ?>
                <ul class="post-categories-list">
                  <?php foreach (explode('|', $post['categories']) as $category): ?>
                    <li><?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?></li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>
              <p><?= nl2br(htmlspecialchars($post['body'], ENT_QUOTES, 'UTF-8')) ?></p>
              <time class="post-created-at" datetime="<?= htmlspecialchars($post['created_at'], ENT_QUOTES, 'UTF-8') ?>">
                <?= htmlspecialchars($post['created_at'], ENT_QUOTES, 'UTF-8') ?>
              </time>
              <div class="post-actions">
                <form action="edit.php" method="get">
                  <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">
                  <input type="hidden" name="type" value="<?= htmlspecialchars($post['post_type'], ENT_QUOTES, 'UTF-8') ?>">
                  <button class="post-action-button" type="submit">編集</button>
                </form>
                <form action="manage.php" method="post" onsubmit="return confirm('この投稿を削除しますか？');">
                  <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['post_manage_csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                  <input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
                  <input type="hidden" name="post_type" value="<?= htmlspecialchars($post['post_type'], ENT_QUOTES, 'UTF-8') ?>">
                  <input type="hidden" name="action" value="delete">
                  <button class="post-action-button post-delete-button" type="submit">削除</button>
                </form>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <p><a href="../index.php">トップへ戻る</a></p>
    </section>
  </main>
</body>

</html>
