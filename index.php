<?php
require "common.php";

$search = trim($_GET['q'] ?? '');
$cuisine = trim($_GET['cuisine'] ?? '');
$restaurantsQuery = "SELECT r.restaurant_id,r.name,r.cuisine_type,r.delivery_fee,r.min_order_amount,r.avg_rating,r.rating_count,
                    COUNT(DISTINCT m.item_id) AS menu_count
                    FROM restaurants r
                    LEFT JOIN categories c ON c.restaurant_id=r.restaurant_id
                    LEFT JOIN menu_items m ON m.category_id=c.category_id AND m.is_available=1
                    WHERE r.is_active=1";
if ($search !== '') {
    $restaurantsQuery .= " AND (r.name LIKE ? OR r.cuisine_type LIKE ? OR EXISTS (
        SELECT 1
        FROM categories search_categories
        JOIN menu_items search_items ON search_items.category_id=search_categories.category_id
        WHERE search_categories.restaurant_id=r.restaurant_id
          AND search_items.is_available=1
          AND (search_items.name LIKE ? OR search_items.description LIKE ?)
    ))";
    $term = "%" . $search . "%";
}
if ($cuisine !== '') {
    $restaurantsQuery .= " AND r.cuisine_type=?";
}
$restaurantsQuery .= " GROUP BY r.restaurant_id ORDER BY r.avg_rating DESC,r.name";
$restaurantStatement = $conn->prepare($restaurantsQuery);
if ($search !== '' && $cuisine !== '') {
    $restaurantStatement->bind_param("sssss", $term, $term, $term, $term, $cuisine);
} elseif ($search !== '') {
    $restaurantStatement->bind_param("ssss", $term, $term, $term, $term);
} elseif ($cuisine !== '') {
    $restaurantStatement->bind_param("s", $cuisine);
}
$restaurantStatement->execute();
$restaurants = $restaurantStatement->get_result()->fetch_all(MYSQLI_ASSOC);

$cuisines = [];
foreach ($conn->query("SELECT DISTINCT cuisine_type FROM restaurants WHERE is_active=1 AND cuisine_type IS NOT NULL AND cuisine_type<>'' ORDER BY cuisine_type") as $row) {
    $cuisines[] = $row['cuisine_type'];
}

$rid = (int)($_GET['r'] ?? 0);
$selectedRestaurant = null;
foreach ($restaurants as $restaurant) {
    if ((int)$restaurant['restaurant_id'] === $rid) {
        $selectedRestaurant = $restaurant;
        break;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    need_login();
    try {
        $cid = (int)$_SESSION['cid'];
        $iid = (int)($_POST['item'] ?? 0);
        $q = max(1, min(20, (int)($_POST['qty'] ?? 1)));
        $st = $conn->prepare("CALL sp_add_to_cart(?,?,?)");
        $st->bind_param("iii", $cid, $iid, $q);
        $st->execute();
        $st->close();
        flash("Added to cart");
    } catch (mysqli_sql_exception $e) {
        flash($e->getMessage(), true);
    }
    header("Location: index.php?r=$rid");
    exit;
}

$restaurantPhotos = [
    "photo-1555939594-58d7cb561ad1",
    "photo-1565299624946-b28f40a0ae38",
    "photo-1568901346375-23c9450c58cd",
    "photo-1569718212165-3a8278d5f624",
    "photo-1559847844-5315695dadae",
    "photo-1571091718767-18b5b1457add",
    "photo-1517248135467-4c7edcad34c4",
    "photo-1565557623262-b51c2513a641"
];
function restaurant_photo($id, $photos) {
    return "https://images.unsplash.com/" . $photos[((int)$id - 1) % count($photos)] . "?auto=format&fit=crop&w=900&q=85";
}

top("Discover restaurants");
?>
<section class="discovery-hero">
    <div class="hero-copy">
        <span class="eyebrow">GOOD FOOD, GOOD MOOD</span>
        <h1>Your next<br>great meal is here.</h1>
        <p>Discover local favourites, explore their menus, and get the good stuff delivered.</p>
        <form class="search-bar" method="get" action="index.php">
            <span class="search-icon" aria-hidden="true">⌕</span>
            <input type="search" name="q" value="<?= h($search) ?>" placeholder="Search restaurants, cuisines or dishes" aria-label="Search restaurants, cuisines or dishes">
            <?php if ($cuisine !== ''): ?><input type="hidden" name="cuisine" value="<?= h($cuisine) ?>"><?php endif; ?>
            <button type="submit">Find food</button>
        </form>
        <div class="hero-perks"><span>✦ Local favourites</span><span>✦ Freshly prepared</span><span>✦ Easy ordering</span></div>
    </div>
    <div class="hero-art" role="img" aria-label="A delicious meal ready to enjoy">
        <div class="hero-art-note"><span>Made for your cravings</span><strong>Fresh picks, every day</strong></div>
    </div>
</section>

<section class="browse-section">
    <div class="section-heading">
        <div><span class="eyebrow">A LITTLE BIT OF EVERYTHING</span><h2>Explore by cuisine</h2></div>
    </div>
    <div class="cuisine-list">
        <a class="cuisine-chip <?= $cuisine === '' ? 'selected' : '' ?>" href="index.php<?= $search !== '' ? '?q=' . urlencode($search) : '' ?>"><span>🍽️</span> All food</a>
        <?php foreach ($cuisines as $cuisineName): ?>
            <a class="cuisine-chip <?= $cuisine === $cuisineName ? 'selected' : '' ?>" href="?cuisine=<?= urlencode($cuisineName) ?><?= $search !== '' ? '&amp;q=' . urlencode($search) : '' ?>"><span>🥘</span><?= h($cuisineName) ?></a>
        <?php endforeach; ?>
    </div>
</section>

<section class="browse-section restaurant-section" id="restaurants">
    <div class="section-heading">
        <div><span class="eyebrow"><?= $search !== '' || $cuisine !== '' ? 'HANDPICKED FOR YOU' : 'THE NEIGHBOURHOOD FAVOURITES' ?></span><h2><?= $selectedRestaurant ? 'More places to love' : 'Restaurants near you' ?></h2></div>
        <span class="result-count"><?= count($restaurants) ?> places</span>
    </div>

    <?php if (!$restaurants): ?>
        <div class="empty-state"><span>🍜</span><h3>No restaurants found</h3><p>Try a different search or pick another cuisine.</p><a class="text-link" href="index.php">Show all restaurants</a></div>
    <?php else: ?>
        <div class="restaurant-grid">
            <?php foreach ($restaurants as $restaurant): ?>
                <a class="restaurant-card <?= $selectedRestaurant && (int)$selectedRestaurant['restaurant_id'] === (int)$restaurant['restaurant_id'] ? 'active' : '' ?>" href="?r=<?= (int)$restaurant['restaurant_id'] ?><?= $search !== '' ? '&amp;q=' . urlencode($search) : '' ?><?= $cuisine !== '' ? '&amp;cuisine=' . urlencode($cuisine) : '' ?>">
                    <div class="restaurant-image">
                        <img src="<?= h(restaurant_photo($restaurant['restaurant_id'], $restaurantPhotos)) ?>" alt="<?= h($restaurant['name']) ?> food" loading="lazy">
                        <span class="delivery-badge">Delivery ₹<?= h(number_format((float)$restaurant['delivery_fee'], 0)) ?></span>
                    </div>
                    <div class="restaurant-info">
                        <div class="restaurant-title"><h3><?= h($restaurant['name']) ?></h3><span class="rating"><?= (int)$restaurant['rating_count'] ? '★ ' . h(number_format((float)$restaurant['avg_rating'], 1)) : 'New' ?></span></div>
                        <p><?= h($restaurant['cuisine_type'] ?: 'Multi-cuisine') ?></p>
                        <div class="restaurant-meta"><span><?= (int)$restaurant['rating_count'] ? '★ ' . number_format((float)$restaurant['avg_rating'], 1) . ' (' . (int)$restaurant['rating_count'] . ' ' . ((int)$restaurant['rating_count'] === 1 ? 'review' : 'reviews') . ')' : 'Be the first to review' ?></span><span><?= (int)$restaurant['menu_count'] ?> dishes</span></div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php if ($selectedRestaurant): ?>
    <section class="menu-section" id="menu">
        <div class="menu-heading">
            <div>
                <span class="eyebrow">MADE FRESH, JUST FOR YOU</span>
                <h2><?= h($selectedRestaurant['name']) ?></h2>
                <p><?= h($selectedRestaurant['cuisine_type']) ?> <span class="dot">·</span> <?= (int)$selectedRestaurant['rating_count'] ? '★ ' . h(number_format((float)$selectedRestaurant['avg_rating'], 1)) . ' (' . (int)$selectedRestaurant['rating_count'] . ' ' . ((int)$selectedRestaurant['rating_count'] === 1 ? 'review' : 'reviews') . ')' : 'No ratings yet' ?> <span class="dot">·</span> Delivery ₹<?= h(number_format((float)$selectedRestaurant['delivery_fee'], 0)) ?> <span class="dot">·</span> Min order ₹<?= h(number_format((float)$selectedRestaurant['min_order_amount'], 0)) ?></p>
            </div>
            <a class="text-link" href="#restaurants">↑ Back to restaurants</a>
        </div>
        <?php
        $menuStatement = $conn->prepare("SELECT c.name AS category,m.item_id,m.name,m.description,m.price,m.is_veg
            FROM menu_items m JOIN categories c ON c.category_id=m.category_id
            WHERE c.restaurant_id=? AND m.is_available=1 ORDER BY c.category_id,m.item_id");
        $selectedId = (int)$selectedRestaurant['restaurant_id'];
        $menuStatement->bind_param("i", $selectedId);
        $menuStatement->execute();
        $menuItems = $menuStatement->get_result();
        $currentCategory = "";
        $hasMenu = false;
        foreach ($menuItems as $item):
            $hasMenu = true;
            if ($item['category'] !== $currentCategory):
                if ($currentCategory !== '') echo "</div>";
                $currentCategory = $item['category'];
                echo "<h3 class='menu-category'>" . h($currentCategory) . "</h3><div class='menu-grid'>";
            endif;
        ?>
            <form method="post" class="menu-item-card">
                <div class="menu-item-copy">
                    <span class="food-mark <?= $item['is_veg'] ? 'veg' : 'nonveg' ?>" title="<?= $item['is_veg'] ? 'Vegetarian' : 'Non-vegetarian' ?>"></span>
                    <h4><?= h($item['name']) ?></h4>
                    <p><?= h($item['description']) ?></p>
                    <strong class="price">₹<?= h(number_format((float)$item['price'], 2)) ?></strong>
                </div>
                <div class="add-item">
                    <input type="hidden" name="item" value="<?= (int)$item['item_id'] ?>">
                    <input type="number" name="qty" value="1" min="1" max="20" aria-label="Quantity for <?= h($item['name']) ?>">
                    <button type="submit">Add +</button>
                </div>
            </form>
        <?php endforeach; if ($hasMenu) echo "</div>"; ?>
        <?php if (!$hasMenu): ?><div class="empty-state"><p>This restaurant hasn't added its menu yet.</p></div><?php endif; ?>
    </section>
    <?php
    $reviewStatement = $conn->prepare("SELECT rv.rating,rv.comment,rv.created_at,cu.full_name
        FROM reviews rv JOIN customers cu ON cu.customer_id=rv.customer_id
        WHERE rv.restaurant_id=? ORDER BY rv.created_at DESC LIMIT 10");
    $reviewStatement->bind_param("i", $selectedId);
    $reviewStatement->execute();
    $restaurantReviews = $reviewStatement->get_result();
    ?>
    <section class="reviews-section" id="reviews">
        <div class="section-heading">
            <div><span class="eyebrow">REAL DINERS, REAL FEEDBACK</span><h2>Guest reviews</h2></div>
            <span class="result-count"><?= (int)$selectedRestaurant['rating_count'] ?> total <?= (int)$selectedRestaurant['rating_count'] === 1 ? 'review' : 'reviews' ?></span>
        </div>
        <?php if (!$restaurantReviews->num_rows): ?>
            <div class="empty-state"><span>☆</span><h3>No reviews yet</h3><p>Order from this restaurant and share your experience after your meal.</p></div>
        <?php else: ?>
            <div class="review-grid">
                <?php foreach ($restaurantReviews as $review): ?>
                    <article class="guest-review">
                        <div class="review-topline"><strong><?= h($review['full_name']) ?></strong><time datetime="<?= h($review['created_at']) ?>"><?= h(date('M j, Y', strtotime($review['created_at']))) ?></time></div>
                        <div class="stars" aria-label="<?= (int)$review['rating'] ?> out of 5 stars"><?= str_repeat("★", (int)$review['rating']) . str_repeat("☆", 5 - (int)$review['rating']) ?></div>
                        <?php if (trim((string)$review['comment']) !== ''): ?><p><?= h($review['comment']) ?></p><?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <p class="review-hint">Only customers with a delivered order can leave a review. <a href="orders.php">View your orders</a></p>
    </section>
<?php endif; ?>

<footer class="site-footer"><span>JANA KITCHEN</span><p>Good food brings everyone together.</p><a href="bookings.php">Looking for a table? Make a reservation →</a></footer>
<?php bottom(); ?>
