<?php
require_once __DIR__ . '/../config/IdGenerator.php';

class Cafe {
    private PDO $pdo;

    // Review aggregates, appended to every café SELECT so any card or
    // page can show "★ 4.5 (12)" without extra queries. Expects the
    // cafes table to be aliased as `c`.
    private const RATING_COLS = ", (SELECT ROUND(AVG(r.rating)::numeric, 1) FROM cafe_reviews r WHERE r.cafe_id = c.cafe_id) AS rating_avg
                                 , (SELECT COUNT(*) FROM cafe_reviews r2 WHERE r2.cafe_id = c.cafe_id) AS rating_count
                                 , (SELECT COUNT(*) FROM orders o WHERE o.cafe_id = c.cafe_id AND o.created_at >= NOW() - INTERVAL '7 days') AS weekly_orders";

    public const AMENITY_LABELS = [
        'wifi'         => 'Fast Wi-Fi',
        'outlets'      => 'Power Outlets',
        'study'        => 'Study-Friendly',
        'late_night'   => 'Late Night',
        'pet_friendly' => 'Pet-Friendly',
        'aircon'       => 'Air-Conditioned',
        'parking'      => 'Parking',
    ];

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function getById(string $cafe_id) {
        $sql = "SELECT c.*" . self::RATING_COLS . " FROM cafes c WHERE c.cafe_id = :cafe_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["cafe_id" => $cafe_id]);
        return $stmt->fetch();
    }

    public function getByOwner(string $owner_user_id) {
        $sql = "SELECT * FROM cafes WHERE owner_user_id = :owner_user_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["owner_user_id" => $owner_user_id]);
        return $stmt->fetch();
    }

    public function create(string $owner_user_id, string $cafe_name, string $description, string $address, ?float $latitude = null, ?float $longitude = null): string {
        $cafe_id = IdGenerator::ulid();
        $sql = "INSERT INTO cafes (cafe_id, owner_user_id, cafe_name, description, address, latitude, longitude)
                VALUES (:cafe_id, :owner_user_id, :cafe_name, :description, :address, :latitude, :longitude)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            "cafe_id"       => $cafe_id,
            "owner_user_id" => $owner_user_id,
            "cafe_name"     => $cafe_name,
            "description"   => $description,
            "address"       => $address,
            "latitude"      => $latitude,
            "longitude"     => $longitude,
        ]);
        return $cafe_id;
    }

    public function update(string $cafe_id, string $cafe_name, string $description, string $address, string $logo_url, string $cover_url, ?float $latitude = null, ?float $longitude = null) {
        $sql = "UPDATE cafes
                SET cafe_name = :cafe_name, description = :description, address = :address,
                    logo_url = :logo_url, cover_url = :cover_url,
                    latitude = :latitude, longitude = :longitude
                WHERE cafe_id = :cafe_id";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([
            "cafe_name"   => $cafe_name,
            "description" => $description,
            "address"     => $address,
            "logo_url"    => $logo_url,
            "cover_url"   => $cover_url,
            "latitude"    => $latitude,
            "longitude"   => $longitude,
            "cafe_id"     => $cafe_id,
        ]);
    }

    public function getNearby(float $lat, float $lng, int $limit = 10): array {
        $sql = "SELECT c.*" . self::RATING_COLS . ", (6371 * acos(
                    LEAST(1.0, GREATEST(-1.0,
                        cos(radians(:lat)) * cos(radians(c.latitude)) *
                        cos(radians(c.longitude) - radians(:lng)) +
                        sin(radians(:lat)) * sin(radians(c.latitude))
                    ))
                )) AS distance_km
                FROM cafes c
                WHERE c.latitude IS NOT NULL AND c.longitude IS NOT NULL
                ORDER BY distance_km ASC
                LIMIT :limit";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':lat', $lat);
        $stmt->bindValue(':lng', $lng);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function search(string $keyword, ?float $lat = null, ?float $lng = null): array {
        if ($lat !== null && $lng !== null) {
            $sql = "SELECT c.*" . self::RATING_COLS . ", (6371 * acos(
                        LEAST(1.0, GREATEST(-1.0,
                            cos(radians(:lat)) * cos(radians(c.latitude)) *
                            cos(radians(c.longitude) - radians(:lng)) +
                            sin(radians(:lat)) * sin(radians(c.latitude))
                        ))
                    )) AS distance_km
                    FROM cafes c
                    WHERE c.cafe_name ILIKE :keyword
                    ORDER BY (CASE WHEN c.latitude IS NOT NULL THEN 0 ELSE 1 END), distance_km ASC, c.cafe_name";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(["keyword" => "%{$keyword}%", "lat" => $lat, "lng" => $lng]);
            return $stmt->fetchAll();
        }

        $sql = "SELECT c.*" . self::RATING_COLS . " FROM cafes c WHERE c.cafe_name ILIKE :keyword ORDER BY c.cafe_name";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["keyword" => "%{$keyword}%"]);
        return $stmt->fetchAll();
    }

    public function getAll(?float $lat = null, ?float $lng = null): array {
        if ($lat !== null && $lng !== null) {
            $sql = "SELECT c.*" . self::RATING_COLS . ", (6371 * acos(
                        LEAST(1.0, GREATEST(-1.0,
                            cos(radians(:lat)) * cos(radians(c.latitude)) *
                            cos(radians(c.longitude) - radians(:lng)) +
                            sin(radians(:lat)) * sin(radians(c.latitude))
                        ))
                    )) AS distance_km
                    FROM cafes c
                    ORDER BY (CASE WHEN c.latitude IS NOT NULL THEN 0 ELSE 1 END), distance_km ASC, c.cafe_id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(["lat" => $lat, "lng" => $lng]);
            return $stmt->fetchAll();
        }

        $sql = "SELECT c.*" . self::RATING_COLS . " FROM cafes c ORDER BY c.cafe_id";
        $stmt = $this->pdo->query($sql);
        return $stmt->fetchAll();
    }

    public function setVerified(string $cafe_id, bool $is_verified) {
        $sql = "UPDATE cafes SET is_verified = :is_verified WHERE cafe_id = :cafe_id";
        $stmt = $this->pdo->prepare($sql);
        // pdo_pgsql turns PHP false into '' which Postgres rejects for
        // boolean columns — bind as 'true'/'false' strings instead.
        return $stmt->execute(["is_verified" => $is_verified ? 'true' : 'false', "cafe_id" => $cafe_id]);
    }

    public static function parseAmenities($raw): array {
        if (is_array($raw)) {
            return array_values(array_filter(array_map('strval', $raw)));
        }
        $s = trim((string) $raw, "{} \t\n\r");
        if ($s === '') return [];
        return array_values(array_filter(array_map(static fn($v) => trim($v, "\"' "), explode(',', $s))));
    }

    public static function isOpenNow(array $cafe): array {
        $openStr  = preg_match('/^\d{2}:\d{2}$/', (string) ($cafe['open_time'] ?? '')) ? $cafe['open_time'] : '08:00';
        $closeStr = preg_match('/^\d{2}:\d{2}$/', (string) ($cafe['close_time'] ?? '')) ? $cafe['close_time'] : '22:00';
        $hoursLabel = date('g:i A', strtotime("1970-01-01 {$openStr}:00")) . ' – ' . date('g:i A', strtotime("1970-01-01 {$closeStr}:00"));

        $override = $cafe['is_open_override'] ?? null;
        if ($override === true || $override === 't' || $override === 'true' || $override === 1 || $override === '1') {
            return ['open' => true, 'label' => 'Open now', 'hours' => $hoursLabel];
        }
        if ($override === false || $override === 'f' || $override === 'false' || $override === 0 || $override === '0') {
            return ['open' => false, 'label' => 'Closed', 'hours' => $hoursLabel];
        }

        $now = new DateTime('now', new DateTimeZone('Asia/Manila'));
        $cur = $now->format('H:i');
        $isOpen = ($closeStr >= $openStr)
            ? ($cur >= $openStr && $cur <= $closeStr)
            : ($cur >= $openStr || $cur <= $closeStr);

        return [
            'open'  => $isOpen,
            'label' => $isOpen ? 'Open now' : 'Closed',
            'hours' => $hoursLabel,
        ];
    }

    public function filterByAmenity(string $amenity, ?float $lat = null, ?float $lng = null): array {
        if ($lat !== null && $lng !== null) {
            $sql = "SELECT c.*" . self::RATING_COLS . ", (6371 * acos(
                        LEAST(1.0, GREATEST(-1.0,
                            cos(radians(:lat)) * cos(radians(c.latitude)) *
                            cos(radians(c.longitude) - radians(:lng)) +
                            sin(radians(:lat)) * sin(radians(c.latitude))
                        ))
                    )) AS distance_km
                    FROM cafes c
                    WHERE :amenity = ANY(c.amenities)
                    ORDER BY (CASE WHEN c.latitude IS NOT NULL THEN 0 ELSE 1 END), distance_km ASC, c.cafe_name";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(["amenity" => $amenity, "lat" => $lat, "lng" => $lng]);
            return $stmt->fetchAll();
        }
        $sql = "SELECT c.*" . self::RATING_COLS . " FROM cafes c WHERE :amenity = ANY(c.amenities) ORDER BY c.cafe_name";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["amenity" => $amenity]);
        return $stmt->fetchAll();
    }

    public function updateStorefrontMeta(
        string $cafe_id,
        array $amenities,
        string $open_time,
        string $close_time,
        ?bool $is_open_override,
        int $stamp_goal,
        string $stamp_reward
    ): bool {
        $valid = array_values(array_intersect(array_keys(self::AMENITY_LABELS), $amenities));
        $pgArr = '{' . implode(',', $valid) . '}';
        $ov = $is_open_override === null ? null : ($is_open_override ? 'true' : 'false');
        $sql = "UPDATE cafes
                SET amenities = :amenities::text[],
                    open_time = :open_time,
                    close_time = :close_time,
                    is_open_override = :override,
                    stamp_goal = :stamp_goal,
                    stamp_reward = :stamp_reward
                WHERE cafe_id = :cafe_id";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([
            "amenities"    => $pgArr,
            "open_time"    => $open_time,
            "close_time"   => $close_time,
            "override"     => $ov,
            "stamp_goal"   => max(2, min(20, $stamp_goal)),
            "stamp_reward" => trim($stamp_reward) !== '' ? mb_substr(trim($stamp_reward), 0, 120) : 'Free Signature Drink',
            "cafe_id"      => $cafe_id,
        ]);
    }
}
