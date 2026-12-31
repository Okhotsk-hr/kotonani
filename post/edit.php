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
$postCategories = [
  'done' => [
    '頑張ったこと',
    '嬉しかったこと',
    '楽しかったこと',
    '挑戦したこと',
    'その他',
  ],
  'plan' => [
    '挑戦してみたいこと',
    '今年達成したい目標',
    '続けたい習慣や取り組み',
    '行ってみたい場所や参加したいこと',
    'その他',
  ],
];
$postTables = [
  'done' => ['posts' => 'kotonani_post', 'categories' => 'kotonani_post_categories'],
  'plan' => ['posts' => 'kotonani_post27', 'categories' => 'kotonani_post27_categories'],
];

if (!is_string($_SESSION['post_manage_csrf_token'] ?? null)) {
  $_SESSION['post_manage_csrf_token'] = bin2hex(random_bytes(32));
}

$rawPostId = $_SERVER['REQUEST_METHOD'] === 'POST'
  ? ($_POST['post_id'] ?? null)
  : ($_GET['id'] ?? null);
$requestedSourceType = $_SERVER['REQUEST_METHOD'] === 'POST'
  ? ($_POST['source_type'] ?? null)
  : ($_GET['type'] ?? 'done');
$postId = filter_var($rawPostId, FILTER_VALIDATE_INT, [
  'options' => ['min_range' => 1],
]);

if (
  $postId === false
  || !is_string($requestedSourceType)
  || !isset($postTypes[$requestedSourceType])
) {
  http_response_code(400);
  exit('投稿の指定が正しくありません。');
}

$sourceType = $requestedSourceType;
$sourceTables = $postTables[$sourceType];

try {
  $statement = getDbConnection()->prepare(
    "SELECT id, body, internal_memo, is_visible, created_at
      FROM {$sourceTables['posts']} WHERE id = :id AND user_id = :user_id"
  );
  $statement->execute([
    'id' => $postId,
    'user_id' => $userId,
  ]);
  $post = $statement->fetch();
} catch (PDOException $exception) {
  error_log('Post edit lookup database error: ' . $exception->getMessage());
  http_response_code(500);
  exit('投稿を読み込めませんでした。DB設定を確認してください。');
}

if (!is_array($post)) {
  http_response_code(404);
  exit('投稿が見つからないか、編集する権限がありません。');
}

$selectedCategories = [];
try {
  $categoryStatement = getDbConnection()->prepare(
    "SELECT category FROM {$sourceTables['categories']} WHERE post_id = :post_id"
  );
  $categoryStatement->execute(['post_id' => $postId]);
  $selectedCategories = array_column($categoryStatement->fetchAll(), 'category');
} catch (PDOException $exception) {
  error_log('Post edit category lookup database error: ' . $exception->getMessage());
  http_response_code(500);
  exit('投稿カテゴリを読み込めませんでした。DB設定を確認してください。');
}

$body = $post['body'];
$postType = $sourceType;
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $submittedToken = $_POST['csrf_token'] ?? null;
  $submittedBody = $_POST['body'] ?? null;
  $submittedType = $_POST['post_type'] ?? null;
  $submittedCategories = $_POST['categories'] ?? null;
  $validatedCategories = [];
  $categoryOptions = is_string($submittedType) && isset($postCategories[$submittedType])
    ? $postCategories[$submittedType]
    : [];

  if (is_array($submittedCategories)) {
    foreach ($submittedCategories as $category) {
      if (!is_string($category) || !in_array($category, $categoryOptions, true)) {
        $validatedCategories = [];
        break;
      }
      $validatedCategories[] = $category;
    }
    $validatedCategories = array_values(array_unique($validatedCategories));
  }

  if (
    !is_string($submittedToken)
    || !hash_equals($_SESSION['post_manage_csrf_token'], $submittedToken)
  ) {
    http_response_code(403);
    $message = '操作を確認できませんでした。ページを再読み込みしてください。';
  } elseif (!is_string($submittedType) || !isset($postTypes[$submittedType])) {
    $message = '投稿の種類を選択してください。';
  } elseif (!is_string($submittedBody) || trim($submittedBody) === '') {
    $message = '投稿内容を入力してください。';
  } elseif (
    preg_match('/\A.{1,16000}\z/us', trim($submittedBody)) !== 1
    || strlen(trim($submittedBody)) > 64000
  ) {
    $message = '投稿は16,000文字以内で入力してください。';
  } elseif (!is_array($submittedCategories) || $validatedCategories === []) {
    $message = 'カテゴリを1つ以上選択してください。';
  } else {
    $body = trim($submittedBody);
    $postType = $submittedType;
    $selectedCategories = $validatedCategories;
    $connection = null;
    try {
      $connection = getDbConnection();
      $connection->beginTransaction();

      $targetTables = $postTables[$postType];
      $targetPostId = $postId;
      if ($sourceType === $postType) {
        $updateStatement = $connection->prepare(
          "UPDATE {$sourceTables['posts']} SET body = :body
            WHERE id = :id AND user_id = :user_id"
        );
        $updateStatement->execute([
          'body' => $body,
          'id' => $postId,
          'user_id' => $userId,
        ]);

        $deleteCategories = $connection->prepare(
          "DELETE FROM {$sourceTables['categories']} WHERE post_id = :post_id"
        );
        $deleteCategories->execute(['post_id' => $postId]);
      } else {
        $insertPost = $connection->prepare(
          "INSERT INTO {$targetTables['posts']}
            (user_id, body, internal_memo, is_visible, created_at)
            VALUES (:user_id, :body, :internal_memo, :is_visible, :created_at)"
        );
        $insertPost->execute([
          'user_id' => $userId,
          'body' => $body,
          'internal_memo' => $post['internal_memo'],
          'is_visible' => $post['is_visible'],
          'created_at' => $post['created_at'],
        ]);
        $targetPostId = $connection->lastInsertId();
      }

      $insertCategory = $connection->prepare(
        "INSERT INTO {$targetTables['categories']} (post_id, category)
          VALUES (:post_id, :category)"
      );
      foreach ($selectedCategories as $category) {
        $insertCategory->execute([
          'post_id' => $targetPostId,
          'category' => $category,
        ]);
      }

      if ($sourceType !== $postType) {
        $deleteSourcePost = $connection->prepare(
          "DELETE FROM {$sourceTables['posts']} WHERE id = :id AND user_id = :user_id"
        );
        $deleteSourcePost->execute([
          'id' => $postId,
          'user_id' => $userId,
        ]);
      }

      $connection->commit();
      $_SESSION['post_manage_flash'] = '投稿を更新しました。';
      header('Location: manage.php');
      exit;
    } catch (PDOException $exception) {
      if ($connection instanceof PDO && $connection->inTransaction()) {
        $connection->rollBack();
      }
      error_log('Post update database error: ' . $exception->getMessage());
      http_response_code(500);
      $message = '投稿を更新できませんでした。DB設定を確認してください。';
    }
  }

  if (is_string($submittedBody)) {
    $body = $submittedBody;
  }
  if (is_string($submittedType) && isset($postTypes[$submittedType])) {
    $postType = $submittedType;
  }
  if (is_array($submittedCategories)) {
    $selectedCategories = $validatedCategories;
  }
}
?>
<!doctype html>
<html lang="ja">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>投稿を編集 | コトナニ</title>
  <link rel="stylesheet" href="../style.css">
</head>

<body>
  <main class="main login-page">
    <section class="section">
      <div class="section-heading">
        <h2>投稿を編集</h2>
      </div>
      <?php if ($message !== ''): ?>
        <p class="login-message" role="alert"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
      <form class="login-form" action="edit.php" method="post">
        <input
          type="hidden"
          name="csrf_token"
          value="<?= htmlspecialchars($_SESSION['post_manage_csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="post_id" value="<?= (int) $postId ?>">
        <input type="hidden" name="source_type" value="<?= htmlspecialchars($sourceType, ENT_QUOTES, 'UTF-8') ?>">
        <label for="post-body">投稿内容
          <textarea id="post-body" name="body" rows="8" maxlength="16000" required><?= htmlspecialchars($body, ENT_QUOTES, 'UTF-8') ?></textarea>
        </label>
        <fieldset class="post-categories">
          <legend>投稿の種類</legend>
          <?php foreach ($postTypes as $type => $label): ?>
            <label class="category-option">
              <input
                type="radio"
                name="post_type"
                value="<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>"
                <?= $postType === $type ? 'checked' : '' ?>
                required>
              <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
            </label>
          <?php endforeach; ?>
        </fieldset>
        <?php foreach ($postCategories as $type => $categories): ?>
          <fieldset
            class="post-categories post-category-options"
            data-post-type="<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>"
            <?= $postType !== $type ? 'hidden' : '' ?>>
            <legend>カテゴリ（1つ以上・複数選択可）</legend>
            <?php foreach ($categories as $category): ?>
              <label class="category-option">
                <input
                  type="checkbox"
                  name="categories[]"
                  value="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>"
                  <?= $postType === $type && in_array($category, $selectedCategories, true) ? 'checked' : '' ?>>
                <span><?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?></span>
              </label>
            <?php endforeach; ?>
          </fieldset>
        <?php endforeach; ?>
        <button class="login-submit" type="submit">変更を保存</button>
      </form>
      <p><a href="manage.php">投稿一覧へ戻る</a></p>
    </section>
  </main>
  <script>
    const postTypeRadios = document.querySelectorAll('input[name="post_type"]');
    const categoryGroups = document.querySelectorAll(".post-category-options");

    const showCategoriesForType = (type) => {
      categoryGroups.forEach((group) => {
        const isHidden = group.dataset.postType !== type;
        group.hidden = isHidden;
        group.disabled = isHidden;
      });
    };

    postTypeRadios.forEach((radio) => {
      radio.addEventListener("change", () => showCategoriesForType(radio.value));
    });
    showCategoriesForType(document.querySelector('input[name="post_type"]:checked').value);
  </script>
</body>

</html>
