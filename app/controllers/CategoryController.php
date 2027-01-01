<?php
/** The six category pages. Entry files at the project root (tech-category.php, ...) call show(). */
final class CategoryController
{
    /** slug => page title, which is also the database category_name */
    private const PAGES = [
        'tech' => 'Tech', 'footwear' => 'Footwear', 'bags' => 'Bags',
        'travel' => 'Travel', 'books' => 'Books', 'furniture' => 'Furniture',
    ];

    public static function show(string $slug): void
    {
        $title = self::PAGES[$slug];
        // Data carried over from the HTML page. The cards on screen currently come from the browser demo
        // catalog (paila-demo-catalog.js), which overrides these lists: remove that override when using the database.
        // This goes into a <script> block unescaped, so encode database rows with
        // json_encode(..., JSON_HEX_TAG | JSON_HEX_AMP) and HTML-escape names in the card script.
        $catalog = rtrim(file_get_contents(__DIR__ . "/../data/categories/$slug.json"));
        $images  = rtrim(file_get_contents(__DIR__ . "/../data/categories/$slug.images.json"));
        // Subcategory pills: use the admin-managed list once the subcategories table has active rows for this
        // category; otherwise keep the list in the JSON file. Own connection, so a database problem cannot stop the page.
        try {
            require_once __DIR__ . '/../../config/db.php';
            $m = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, (int) DB_PORT);
            $res = $m->query("SELECT s.name FROM subcategories s JOIN categories c ON c.category_id = s.category_id WHERE c.category_name = '" . $m->real_escape_string($title) . "' AND s.is_active = 1 ORDER BY s.display_order, s.name");
            $names = array_column($res->fetch_all(MYSQLI_ASSOC), 'name');
            $m->close();
            $data = json_decode($catalog, true);
            if ($names && is_array($data)) {
                $key = array_key_first($data);
                $data[$key]['sub'] = $names;
                $catalog = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        } catch (Throwable $e) { /* keep the JSON list */ }
        require __DIR__ . '/../views/categories/show.php';
    }
}
