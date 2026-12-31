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
$requestedType = $_SERVER['REQUEST_METHOD'] === 'POST'
  ? ($_POST['post_type'] ?? null)
  : ($_GET['type'] ?? 'done');
$selectedType = is_string($requestedType) && isset($postTypes[$requestedType])
  ? $requestedType
  : 'done';

if (!is_string($_SESSION['post_csrf_token'] ?? null)) {
  $_SESSION['post_csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $submittedToken = $_POST['csrf_token'] ?? null;
  if (
    !is_string($submittedToken)
    || !hash_equals($_SESSION['post_csrf_token'], $submittedToken)
  ) {
    http_response_code(403);
    $message = '投稿を確認できませんでした。ページを再読み込みしてお試しください。';
  } else {
    $body = $_POST['body'] ?? null;
    $submittedType = $_POST['post_type'] ?? null;
    $submittedCategories = $_POST['categories'] ?? null;
    $selectedCategories = [];

    if (
      is_array($submittedCategories)
      && is_string($submittedType)
      && isset($postCategories[$submittedType])
    ) {
      foreach ($submittedCategories as $category) {
        if (!is_string($category) || !in_array($category, $postCategories[$submittedType], true)) {
          $selectedCategories = [];
          break;
        }
        $selectedCategories[] = $category;
      }
      $selectedCategories = array_values(array_unique($selectedCategories));
    }

    if (!is_string($submittedType) || !isset($postTypes[$submittedType])) {
      $message = '投稿の種類を選択してください。';
    } elseif (!is_array($submittedCategories) || $selectedCategories === []) {
      $message = 'カテゴリを1つ以上選択してください。';
    } elseif (!is_string($body) || trim($body) === '') {
      $message = '投稿内容を入力してください。';
    } else {
      $body = trim($body);
      if (preg_match('/\A.{1,16000}\z/us', $body) !== 1 || strlen($body) > 64000) {
        $message = '投稿は16,000文字以内で入力してください。';
      } else {
        $connection = null;
        try {
          $tables = $postTables[$submittedType];
          $connection = getDbConnection();
          $connection->beginTransaction();
          $statement = $connection->prepare(
            "INSERT INTO {$tables['posts']} (user_id, body) VALUES (:user_id, :body)"
          );
          $statement->execute([
            'user_id' => $userId,
            'body' => $body,
          ]);
          $postId = $connection->lastInsertId();
          $categoryStatement = $connection->prepare(
            "INSERT INTO {$tables['categories']} (post_id, category)
              VALUES (:post_id, :category)"
          );
          foreach ($selectedCategories as $category) {
            $categoryStatement->execute([
              'post_id' => $postId,
              'category' => $category,
            ]);
          }
          $connection->commit();
          $_SESSION['post_flash'] = '投稿しました。';
          header('Location: ../index.php?view=' . rawurlencode($submittedType));
          exit;
        } catch (PDOException $exception) {
          if ($connection instanceof PDO && $connection->inTransaction()) {
            $connection->rollBack();
          }
          error_log('Post creation database error: ' . $exception->getMessage());
          http_response_code(500);
          $message = '投稿を保存できませんでした。DB設定を確認してください。';
        }
      }
    }
  }
}
?>
<!doctype html>
<html lang="ja">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>投稿 | コトナニ</title>
  <link rel="stylesheet" href="../style.css">
</head>

<body>
  <main class="main login-page">
    <section class="section">
      <div class="section-heading">
        <h2>投稿する</h2>
      </div>
      <?php if ($message !== ''): ?>
        <p class="login-message" role="alert"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
      <form class="login-form" action="index.php" method="post">
        <input
          type="hidden"
          name="csrf_token"
          value="<?= htmlspecialchars($_SESSION['post_csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
        <div class="post-type-options" role="group" aria-label="投稿の種類">
          <?php foreach ($postTypes as $type => $label): ?>
            <label class="category-option">
              <input
                type="radio"
                name="post_type"
                value="<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>"
                <?= $selectedType === $type ? 'checked' : '' ?>
                required>
              <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
            </label>
          <?php endforeach; ?>
        </div>
        <label for="post-body">投稿内容
          <textarea
            id="post-body"
            name="body"
            rows="8"
            maxlength="16000"
            required><?= htmlspecialchars(is_string($_POST['body'] ?? null) ? $_POST['body'] : '', ENT_QUOTES, 'UTF-8') ?></textarea>
        </label>
        <?php foreach ($postCategories as $type => $categories): ?>
          <fieldset
            class="post-categories post-category-options"
            data-post-type="<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>"
            <?= $selectedType !== $type ? 'hidden' : '' ?>>
            <legend>カテゴリ（1つ以上・複数選択可）</legend>
            <?php foreach ($categories as $category): ?>
              <label class="category-option">
                <input
                  type="checkbox"
                  name="categories[]"
                  value="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>"
                  <?= $selectedType === $type && in_array($category, is_array($_POST['categories'] ?? null) ? $_POST['categories'] : [], true) ? 'checked' : '' ?>>
                <span><?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?></span>
              </label>
            <?php endforeach; ?>
          </fieldset>
        <?php endforeach; ?>
        <button class="login-submit" type="submit">投稿する</button>
      </form>
      <p><a href="../index.php">トップへ戻る</a></p>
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
