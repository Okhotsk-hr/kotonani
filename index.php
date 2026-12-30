<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/db/db.php';

$userId = $_SESSION['user_id'] ?? null;
if (is_string($userId) && !isset($_SESSION['logout_csrf_token'])) {
  $_SESSION['logout_csrf_token'] = bin2hex(random_bytes(32));
}

$postFlash = $_SESSION['post_flash'] ?? null;
unset($_SESSION['post_flash']);

$postCategories = [
  '頑張ったこと',
  '嬉しかったこと',
  '楽しかったこと',
  '挑戦したこと',
  'その他',
];
$requestedCategory = $_GET['category'] ?? 'all';
$selectedCategory = is_string($requestedCategory)
  && ($requestedCategory === 'all' || in_array($requestedCategory, $postCategories, true))
    ? $requestedCategory
    : null;

$posts = [];
$postLoadError = $selectedCategory === null;
if ($postLoadError) {
  http_response_code(400);
}

if (!$postLoadError) {
  try {
    $query = "SELECT posts.body, GROUP_CONCAT(categories.category ORDER BY categories.category SEPARATOR '|') AS categories
      FROM kotonani_post AS posts
      LEFT JOIN kotonani_post_categories AS categories ON categories.post_id = posts.id
      WHERE posts.is_visible = 1 ";
    $parameters = [];
    if ($selectedCategory !== 'all') {
      $query .= 'AND EXISTS (
          SELECT 1
          FROM kotonani_post_categories AS selected_categories
          WHERE selected_categories.post_id = posts.id
            AND selected_categories.category = :category
        ) ';
      $parameters['category'] = $selectedCategory;
    }
    $query .= 'GROUP BY posts.id, posts.body ORDER BY RAND() LIMIT 10';

    $statement = getDbConnection()->prepare($query);
    $statement->execute($parameters);
    $posts = $statement->fetchAll();
  } catch (PDOException $exception) {
    error_log('Post list database error: ' . $exception->getMessage());
    http_response_code(500);
    $postLoadError = true;
  }
}
?>
<!doctype html>
<html lang="ja">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>コトナニ | 今年何した？</title>
  <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>

<body>
  <header class="header">
    <div class="header-inner">
      <a class="brand" href="index.php" aria-label="コトナニトップ">
        <span class="brand-main">コトナニ</span>
        <span class="brand-sub">今年何した？</span>
      </a>
      <nav class="nav" aria-label="メインナビゲーション">
        <a class="active" href="#">ホーム</a>
        <a href="#calendar">カレンダー</a>
        <a href="aboutkotonani.php">コトナニとは</a>
        <a href="https://forms.gle/rWcuK3W2ozQU4vP88" target="_blank" rel="noopener noreferrer">リクエスト</a>
      </nav>
      <div class="header-actions">
        <?php if (is_string($userId)): ?>
          <details class="account-menu">
            <summary class="login-button"><?= htmlspecialchars($userId, ENT_QUOTES, 'UTF-8') ?></summary>
            <div class="account-menu-panel">
              <form action="post/manage.php" method="get">
                <button type="submit">自分の投稿を管理</button>
              </form>
              <form action="login/logout.php" method="post">
                <input
                  type="hidden"
                  name="csrf_token"
                  value="<?= htmlspecialchars($_SESSION['logout_csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit">ログアウト</button>
              </form>
            </div>
          </details>
        <?php else: ?>
          <a class="login-button" href="login/login.php">ログイン/新規登録</a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <main class="main">
    <section class="section" id="calendar">
      <div class="section-heading">
        <div>
          <h2>カレンダー</h2>
        </div>
      </div>
      <div class="calendar-shell">
        <div class="calendar-grid" id="calendar-grid">
        </div>
      </div>
    </section>
    <section class="section">
      <div class="section-heading">
        <h2>みんなが今年やったこと</h2>
        <?php if (is_string($userId)): ?>
          <form class="post-button-form" action="post/index.php" method="get">
            <button class="post-button" type="submit">投稿する</button>
          </form>
        <?php endif; ?>
      </div>
      <form class="post-category-filter-form" action="index.php" method="get">
        <label for="post-category-filter">カテゴリ</label>
        <select id="post-category-filter" name="category">
          <option value="all" <?= $selectedCategory === 'all' ? 'selected' : '' ?>>すべて</option>
        <?php foreach ($postCategories as $category): ?>
          <option
            value="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>"
            <?= $selectedCategory === $category ? 'selected' : '' ?>>
            <?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>
          </option>
        <?php endforeach; ?>
        </select>
      </form>
      <?php if (is_string($postFlash)): ?>
        <p class="login-message" role="status"><?= htmlspecialchars($postFlash, ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
      <?php if ($postLoadError): ?>
        <p class="login-message" role="alert">
          <?= $selectedCategory === null
            ? '指定されたカテゴリはありません。'
            : '投稿を読み込めませんでした。投稿テーブルの設定を確認してください。' ?>
        </p>
      <?php elseif ($posts === []): ?>
        <p class="login-message">
          <?= $selectedCategory === 'all' ? '投稿はまだありません。' : 'このカテゴリの投稿はまだありません。' ?>
        </p>
      <?php else: ?>
        <div class="post-list">
          <?php foreach ($posts as $post): ?>
            <?php if (is_string($post['body'] ?? null)): ?>
              <article class="post-card">
                <p><?= nl2br(htmlspecialchars($post['body'], ENT_QUOTES, 'UTF-8')) ?></p>
                <?php if (is_string($post['categories'] ?? null) && $post['categories'] !== ''): ?>
                  <ul class="post-categories-list">
                    <?php foreach (explode('|', $post['categories']) as $category): ?>
                      <li><?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?></li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </article>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

  </main>

  <script>
    document.getElementById("post-category-filter").addEventListener("change", (event) => {
      event.currentTarget.form.requestSubmit();
    });

    const weekdays = ["日", "月", "火", "水", "木", "金", "土"];
    const calendarDays = [];
    const today = new Date();

    for (let year = 2026, month = 11, day = 25; ; day++) {
      const date = new Date(year, month, day);
      if (date.getFullYear() === 2027 && date.getMonth() === 0 && date.getDate() > 6) break;
      calendarDays.push({
        date,
        label: `${date.getMonth() + 1}/${date.getDate()}`
      });
      if (date.getFullYear() === 2027 && date.getMonth() === 0 && date.getDate() === 6) break;
    }

    const grid = document.getElementById("calendar-grid");
    const leadingBlanks = Array(calendarDays[0].date.getDay()).fill(
      '<div class="day blank" aria-hidden="true"></div>'
    ).join("");
    grid.innerHTML = weekdays.map((weekday) =>
      `<div class="calendar-weekday">${weekday}</div>`
    ).join("") + leadingBlanks + calendarDays.map(({ date, label }) => {
      const weekday = weekdays[date.getDay()];
    const isToday = date.getFullYear() === today.getFullYear()
      && date.getMonth() === today.getMonth()
      && date.getDate() === today.getDate();
    return `<button class="day${isToday ? " today" : ""}" type="button"${isToday ? ' aria-current="date"' : ""}><span class="day-number">${label}</span><span class="day-week">${weekday}</span></button>`;
    }).join("");
  </script>
</body>

</html>