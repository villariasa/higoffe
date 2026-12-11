<?php
require_once __DIR__ . '/../config/IdGenerator.php';
require_once __DIR__ . '/PostImage.php';

class Post {
    private PDO $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    /**
     * Shared SELECT + JOINs for feed queries. Expects :viewer_user_id and
     * :viewer_saved in execute() params.
     */
    private function baseSelect(string $extraCols = ''): string {
        return "SELECT p.*,
                       u.full_name AS author_name, u.avatar_url AS author_avatar_url,
                       c.cafe_name, c.logo_url, c.is_verified AS cafe_verified,
                       tc.cafe_name AS tagged_cafe_name,
                       tp.product_name AS tagged_product_name, tp.image_url AS tagged_product_image,
                       tp.base_price AS tagged_product_price, tp.cafe_id AS tagged_product_cafe_id,
                       (SELECT COUNT(*) FROM post_likes pl WHERE pl.post_id = p.post_id) AS like_count,
                       (SELECT COUNT(*) FROM post_comments pc WHERE pc.post_id = p.post_id) AS comment_count,
                       EXISTS (
                           SELECT 1 FROM post_likes pl2
                           WHERE pl2.post_id = p.post_id AND pl2.user_id = :viewer_user_id
                       ) AS liked_by_viewer,
                       EXISTS (
                           SELECT 1 FROM post_saves ps
                           WHERE ps.post_id = p.post_id AND ps.user_id = :viewer_saved
                       ) AS saved_by_viewer" . $extraCols . "
                FROM posts p
                JOIN users u ON p.author_user_id = u.user_id
                LEFT JOIN cafes c ON p.cafe_id = c.cafe_id
                LEFT JOIN cafes tc ON p.tagged_cafe_id = tc.cafe_id
                LEFT JOIN products tp ON p.product_id = tp.product_id AND tp.is_deleted = FALSE";
    }

    private function excludeClause(array $exclude_ids): string {
        $cleanEx = [];
        foreach ($exclude_ids as $id) {
            $id = trim((string) $id);
            if (IdGenerator::isValid($id)) {
                $cleanEx[$id] = $this->pdo->quote($id);
            }
        }
        return !empty($cleanEx) ? ' AND p.post_id NOT IN (' . implode(',', $cleanEx) . ')' : '';
    }

    // Main social feed — optionally filtered to one café or one author.
    public function getFeed(string $viewer_user_id, ?string $only_cafe_id = null, ?string $only_author_id = null, int $limit = 30) {
        $sql = $this->baseSelect();
        $params = ["viewer_user_id" => $viewer_user_id, "viewer_saved" => $viewer_user_id];
        $conditions = ["p.is_deleted = FALSE"];
        if ($only_cafe_id !== null) {
            $conditions[] = "(p.cafe_id = :cafe_id OR p.tagged_cafe_id = :cafe_id)";
            $params["cafe_id"] = $only_cafe_id;
        } else {
            $conditions[] = "(p.visibility = 'public' OR p.author_user_id = :viewer_vis)";
            $params["viewer_vis"] = $viewer_user_id;
        }
        if ($only_author_id !== null) {
            $conditions[] = "p.author_user_id = :author_id";
            $params["author_id"] = $only_author_id;
        }
        $sql .= " WHERE " . implode(" AND ", $conditions);
        $sql .= " ORDER BY p.created_at DESC LIMIT " . max(1, min(100, $limit));
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // "For You" discovery feed: keeps brand-new posts (< 2 hours) near the top,
    // randomizes the rest, and skips recently seen $exclude_ids.
    public function getDiscoveryFeed(string $viewer_user_id, int $limit = 25, array $exclude_ids = []): array {
        $base = $this->baseSelect() . "
                WHERE p.is_deleted = FALSE
                  AND (p.visibility = 'public' OR p.author_user_id = :viewer_vis)";
        $exClause = $this->excludeClause($exclude_ids);
        $order = " ORDER BY (CASE WHEN p.created_at > NOW() - INTERVAL '2 hours' THEN 0 ELSE 1 END) ASC, RANDOM() LIMIT " . max(1, min(60, $limit));

        $params = [
            'viewer_user_id' => $viewer_user_id,
            'viewer_saved'   => $viewer_user_id,
            'viewer_vis'     => $viewer_user_id,
        ];
        $stmt = $this->pdo->prepare($base . $exClause . $order);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        if (count($rows) < 5 && $exClause !== '') {
            $stmt = $this->pdo->prepare($base . $order);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
        }
        return $rows;
    }

    // "Following" feed: posts by people or cafés the viewer follows (plus own posts).
    public function getFollowingFeed(string $viewer_user_id, int $limit = 25, array $exclude_ids = []): array {
        $exClause = $this->excludeClause($exclude_ids);
        $sql = $this->baseSelect() . "
                WHERE p.is_deleted = FALSE
                  AND (p.visibility = 'public' OR p.author_user_id = :viewer_vis)
                  AND (
                      p.author_user_id = :viewer_self
                      OR p.author_user_id IN (SELECT followed_user_id FROM user_follows WHERE follower_user_id = :viewer_uf)
                      OR p.cafe_id IN (SELECT cafe_id FROM follows WHERE customer_user_id = :viewer_cf)
                      OR p.tagged_cafe_id IN (SELECT cafe_id FROM follows WHERE customer_user_id = :viewer_tcf)
                  )" . $exClause . "
                ORDER BY p.created_at DESC
                LIMIT " . max(1, min(60, $limit));

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'viewer_user_id' => $viewer_user_id,
            'viewer_saved'   => $viewer_user_id,
            'viewer_vis'     => $viewer_user_id,
            'viewer_self'    => $viewer_user_id,
            'viewer_uf'      => $viewer_user_id,
            'viewer_cf'      => $viewer_user_id,
            'viewer_tcf'     => $viewer_user_id,
        ]);
        return $stmt->fetchAll();
    }

    // "Nearby" feed: posts from or tagged at cafés with coordinates, sorted by distance.
    public function getNearbyFeed(string $viewer_user_id, float $lat, float $lng, int $limit = 25, array $exclude_ids = []): array {
        $exClause = $this->excludeClause($exclude_ids);
        $distExpr = "(6371 * acos(
            LEAST(1.0, GREATEST(-1.0,
                cos(radians(:lat1)) * cos(radians(COALESCE(c.latitude, tc.latitude))) *
                cos(radians(COALESCE(c.longitude, tc.longitude)) - radians(:lng1)) +
                sin(radians(:lat2)) * sin(radians(COALESCE(c.latitude, tc.latitude)))
            ))
        ))";
        $sql = $this->baseSelect(", {$distExpr} AS distance_km") . "
                WHERE p.is_deleted = FALSE
                  AND (p.visibility = 'public' OR p.author_user_id = :viewer_vis)
                  AND COALESCE(c.latitude, tc.latitude) IS NOT NULL
                  AND COALESCE(c.longitude, tc.longitude) IS NOT NULL" . $exClause . "
                ORDER BY distance_km ASC, p.created_at DESC
                LIMIT " . max(1, min(60, $limit));

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'viewer_user_id' => $viewer_user_id,
            'viewer_saved'   => $viewer_user_id,
            'viewer_vis'     => $viewer_user_id,
            'lat1'           => $lat,
            'lng1'           => $lng,
            'lat2'           => $lat,
        ]);
        return $stmt->fetchAll();
    }

    // "Sips" feed: short 15s coffee-break videos, newest first.
    public function getSipsFeed(string $viewer_user_id, int $limit = 25, array $exclude_ids = []): array {
        $exClause = $this->excludeClause($exclude_ids);
        $sql = $this->baseSelect() . "
                WHERE p.is_deleted = FALSE
                  AND p.post_type = 'sip'
                  AND (p.visibility = 'public' OR p.author_user_id = :viewer_vis)" . $exClause . "
                ORDER BY p.created_at DESC
                LIMIT " . max(1, min(60, $limit));
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'viewer_user_id' => $viewer_user_id,
            'viewer_saved'   => $viewer_user_id,
            'viewer_vis'     => $viewer_user_id,
        ]);
        return $stmt->fetchAll();
    }

    // Single post with full metadata — used by feed/post.php.
    public function getByIdWithMeta(string $viewer_user_id, string $post_id) {
        $sql = $this->baseSelect() . " WHERE p.post_id = :post_id AND p.is_deleted = FALSE";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            "viewer_user_id" => $viewer_user_id,
            "viewer_saved"   => $viewer_user_id,
            "post_id"        => $post_id,
        ]);
        return $stmt->fetch();
    }

    public function getById(string $post_id) {
        $sql = "SELECT * FROM posts WHERE post_id = :post_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["post_id" => $post_id]);
        return $stmt->fetch();
    }

    public function create(
        string $author_user_id,
        ?string $cafe_id,
        string $caption,
        array $image_urls,
        ?string $product_id = null,
        ?string $tagged_cafe_id = null,
        string $visibility = 'public',
        string $post_type = 'moment',
        ?string $video_url = null,
        ?int $video_duration = null,
        ?string $brew_tag = null
    ): string {
        $visibility = $visibility === 'cafe_only' ? 'cafe_only' : 'public';
        $post_type  = $post_type === 'sip' ? 'sip' : 'moment';
        $post_id = IdGenerator::ulid();
        $cover_image = $image_urls[0] ?? '';
        $sql = "INSERT INTO posts (post_id, author_user_id, cafe_id, tagged_cafe_id, product_id, visibility, caption, image_url, post_type, video_url, video_duration, brew_tag)
                VALUES (:post_id, :author_user_id, :cafe_id, :tagged_cafe_id, :product_id, :visibility, :caption, :image_url, :post_type, :video_url, :video_duration, :brew_tag)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            "post_id"        => $post_id,
            "author_user_id" => $author_user_id,
            "cafe_id"        => $cafe_id ?: null,
            "tagged_cafe_id" => $tagged_cafe_id ?: null,
            "product_id"     => $product_id ?: null,
            "visibility"     => $visibility,
            "caption"        => $caption,
            "image_url"      => $cover_image,
            "post_type"      => $post_type,
            "video_url"      => $video_url,
            "video_duration" => $video_duration,
            "brew_tag"       => $brew_tag,
        ]);

        $postImageModel = new PostImage($this->pdo);
        foreach ($image_urls as $i => $url) {
            $postImageModel->create($post_id, $url, $i);
        }
        return $post_id;
    }

    public function delete(string $post_id) {
        $sql = "UPDATE posts SET is_deleted = TRUE WHERE post_id = :post_id";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute(["post_id" => $post_id]);
    }
}
