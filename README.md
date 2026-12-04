# <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/cup-chart-bar.svg" width="32" height="32" align="center" onerror="this.style.display='none'" /> Higoffe — Café Social Networking & Chat-Based Ordering Platform
### *"Kape ta, storya ta."* — BSIS Final Project (Four-Member Student Team)

[![PHP](https://img.shields.io/badge/PHP-8.2-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-38B2AC?style=for-the-badge&logo=tailwind-css&logoColor=white)](https://tailwindcss.com/)
[![Supabase](https://img.shields.io/badge/Supabase-PostgreSQL-3ECF8E?style=for-the-badge&logo=supabase&logoColor=white)](https://supabase.com/)
[![Turbo](https://img.shields.io/badge/Hotwire-Turbo_8-6B57FF?style=for-the-badge&logo=turbo&logoColor=white)](https://turbo.hotwired.dev/)
[![Cloudflare R2](https://img.shields.io/badge/Cloudflare-R2_Storage-F38020?style=for-the-badge&logo=cloudflare&logoColor=white)](https://developers.cloudflare.com/r2/)
[![PayMongo](https://img.shields.io/badge/PayMongo-Payments-0A1F44?style=for-the-badge)](https://www.paymongo.com/)

---

## <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/sparkles.svg" width="22" height="22" align="center" /> Project Overview

**Higoffe** is a café-focused social networking and chat-based ordering platform built for independent coffee shops, cafés, and small beverage businesses. Rather than a conventional cart-and-checkout flow, Higoffe is **chat-first**: customers discover cafés through a social feed, follow their favorites, and work out exactly what they want through a real conversation with the seller — customizations, substitutions, questions and all — before the seller converts that conversation into a structured, priced order card the customer confirms.

The system runs on **PostgreSQL** (via Supabase) — **23 relational tables** spanning identity, café/menu catalog, the social feed, real-time chat, the seller inquiry queue, and the full order lifecycle — accessed through modular native **PHP 8.2 (PDO)** OOP model classes, styled with a warm coffeehouse-themed **Tailwind CSS** UI, and wired together with **Hotwire Turbo** for SPA-style navigation and plain polling-based JavaScript for chat/queue/notifications (no SPA framework, no Composer dependencies, no WebSocket server to operate).

### Key Design Principles
- **Social-first, chat-to-order second** — the feed/profiles/follows are the landing experience; ordering is reached *through* a conversation, not a separate storefront.
- **No auto-increment primary keys** — every table's ID is app-assigned via `IdGenerator::next()` (`MAX(pk)+1`) rather than `SERIAL`, per the project's architectural constraint (see `migrations/014_no_autoincrement.sql`).
- **Soft delete over hard delete** — posts and products flag `is_deleted` instead of being destroyed, so likes/comments/order history never dangle on a foreign-key crash.
- **Verified-buyer gated reviews** — a customer can only review a café or a product after a `Completed` order actually containing it; enforced server-side, not just hidden in the UI.
- **Guarded order state machine** — `Order::transition()` only allows specific status-to-status moves (`Pending → Confirmed → Preparing → Ready for Pickup / Out for Delivery → Completed`, plus `Cancelled`), never an arbitrary status write.
- **Atomic inquiry claiming** — the seller inquiry queue uses a single atomic `UPDATE ... WHERE assigned_seller_user_id IS NULL` claim so two sellers can never grab the same waiting customer.
- **Dialog-free UI** — no native `alert()/confirm()/prompt()` on customer/seller surfaces; a custom toast system and two-tap `data-confirm` pattern replace them everywhere except the admin panel.
- **Privacy-conscious location** — a customer's coordinates are never stored, only cached in `sessionStorage` per request; only café (business) coordinates live in the database.

---

## <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/squares-2x2.svg" width="22" height="22" align="center" /> Core Features & Modules

### <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/lock-closed.svg" width="18" height="18" align="center" /> 1. Authentication & Roles
- Customer and seller registration, plus **Google OAuth** sign-in/sign-up with a role-choice step for new Google accounts.
- Hand-rolled SMTP **email verification** (no Composer mail library) — registration no longer auto-logs-in; login blocks unverified accounts; resend-link flow; expired-token handling.
- Session-based auth with role-based access control (`customer` / `seller` / `admin`), enforced server-side on every protected endpoint.
- Per-route request **rate limiting** (`includes/rate_limit.php`) on sensitive actions (login, registration, password resets).

### <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/rectangle-stack.svg" width="18" height="18" align="center" /> 2. Social Feed
- Global feed of café posts **and** personal customer posts (`posts.author_user_id` always the real poster; `cafe_id` optional — set only when a seller posts *as* their café).
- Multi-photo carousel per post (`post_images`), AJAX likes and flat (non-nested) comments, check-ins (*"Jane is at Higoffe Coffee"*) via `tagged_cafe_id`, and `public` vs. `cafe_only` post visibility.
- Posts can tag a specific product — rendered as a clickable product chip linking to the menu item.
- Permalink pages, copy-link sharing, and relative "Just now / 5 mins ago" timestamps everywhere.

### <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/building-storefront.svg" width="18" height="18" align="center" /> 3. Café Profiles & Discovery
- Seller-managed café profile: name, description, address, logo, cover photo, geolocation pin.
- Customer-facing **Discover** page and header **search**; café page combines menu + feed + reviews + a follow button + a chat-entry button.
- **"Cafés near you"** — plain-SQL Haversine distance query (no PostGIS/maps API key needed) once a customer grants browser location access; coordinates are session-only on the customer side, persisted only for cafés. Distance badges + a one-tap "Directions" deep link to Google Maps.
- Verified-buyer **café reviews** (one per customer, upsert on re-review) with star-rating aggregates shown on every café card.

### <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/tag.svg" width="18" height="18" align="center" /> 4. Menu Management
- Full product CRUD: name, description, base price, photo, availability toggle, soft delete.
- **Sizes** and **add-ons** per product, each with its own price delta.
- Product **likes** and verified-buyer **product reviews**, with a dedicated product detail page and rating aggregates on every menu card.

### <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/chat-bubble-left-right.svg" width="18" height="18" align="center" /> 5. Customer ⇄ Seller Chat
- Real-time-feeling **AJAX-polled** messaging (3-second interval; self-clearing when the DOM/conversation is gone), with a **true two-pane desktop messenger** layout and a single-pane mobile view.
- Messenger-style bubbles with avatars, read receipts, **typing indicators**, message **reactions** and replies, image attachments, and a centered muted `system` message type for scripted auto-replies ("a barista will be with you shortly").
- Peer-to-peer chat (`chat/start_peer.php`) in addition to customer↔café inquiry chat.

### <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/queue-list.svg" width="18" height="18" align="center" /> 6. Seller Inquiry Queue
- **Waiting → Active → Resolved** tabs, ordered by waiting time, with an "Accepted since..." badge.
- **Atomic claim** — `queue/claim.php` assigns a waiting inquiry to exactly one seller, eliminating the double-handling race condition.
- 8–10 second badge polling (`poll_queue.php`) keeps the unclaimed count live without a push server.

### <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/shopping-bag.svg" width="18" height="18" align="center" /> 7. Chat-to-Order & Order Management
- The platform's signature feature: a seller builds a structured **order card** (products, sizes, add-ons, quantities, additional charges, computed total) directly inside the conversation; the customer reviews and confirms it, and confirming turns it into a real `orders` row.
- Guarded status workflow: **Pending → Confirmed → Preparing → Ready for Pickup / Out for Delivery → Completed**, plus **Cancelled** — transitions are only ever made through `Order::transition()`, never a raw status write.
- Pickup or delivery fulfillment, customer order history, one-tap **reorder**, and a dedicated seller order dashboard with 7-day revenue/completed-order stat cards.

### <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/credit-card.svg" width="18" height="18" align="center" /> 8. Payments
- **Manual payment-proof flow** (primary path): customer uploads a GCash/bank-transfer screenshot, seller reviews and confirms it (`payment_status`: `unpaid → proof_submitted → confirmed`).
- **PayMongo online checkout** integration alongside it — hosted checkout, QR-code payment, webhook confirmation, and a polling return page for digital payment methods.

### <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/bell-alert.svg" width="18" height="18" align="center" /> 9. Notifications
- In-app notification feed (new messages, inquiry acceptance, order status changes, moderation actions) with a header badge and drawer, backed by background polling.

### <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/shield-check.svg" width="18" height="18" align="center" /> 10. Admin Panel
- Dark-coffee persistent sidebar (desktop) / sticky top bar (mobile) shell shared across every admin page.
- Stats dashboard with a pending-reports alert, user management (suspend/unsuspend), café verification, card-grid **post moderation**, a **content-moderation reports** inbox (customers flag a post or café), admin-editable **SMTP settings** (stored in the DB, takes priority over env vars/config files), and a **sales report** (date-range revenue, order counts by status, top products).

### <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/device-phone-mobile.svg" width="18" height="18" align="center" /> 11. Interface & Interaction Layer
- **Desktop 3-column shell:** sticky left sidebar (logo, location chip, nav, notifications, user mini-card) + a right rail (search, popular/nearby cafés, trending drinks, suggested-to-follow). Mobile keeps a single-column layout with a bottom nav.
- **Hotwire Turbo 8** (CDN, no build step) swaps page bodies without full reloads; NProgress gives a slim top loading bar on navigations and background fetches.
- Onboarding **product tour** (driver.js) for first-time users, image cropping (Cropper.js) on avatar/logo/cover uploads, and a lightbox for post/photo viewing.
- **Dialog-free UX:** a custom toast system and two-tap `data-confirm` inline confirmations replace every native `alert/confirm/prompt` on customer/seller pages.

### <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/cloud-arrow-up.svg" width="18" height="18" align="center" /> 12. Media Uploads
- Browser-to-**Cloudflare R2** direct uploads via a signed, HMAC-token, short-expiry URL scheme (no AWS SDK, no signing logic in PHP) — used for menu photos, café logo/cover, post photos, profile avatars, chat images, and payment-proof screenshots.

---

## <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/circle-stack.svg" width="22" height="22" align="center" /> Database Schema Overview (23 Tables)

Higoffe's schema (`schema.sql`, with 19 incremental migrations layered on top in `migrations/`) is organized into six domains:

| Domain | Tables |
| :--- | :--- |
| **Identity** | `users` |
| **Café & Catalog** | `cafes`, `products`, `product_sizes`, `product_addons` |
| **Social Feed** | `posts`, `post_images`, `post_likes`, `post_comments`, `follows`, `user_follows` |
| **Chat** | `conversations`, `messages` |
| **Orders & Payments** | `order_statuses`, `orders`, `order_items`, `order_item_addons` |
| **Reviews, Moderation & Platform** | `product_reviews`, `product_likes`, `cafe_reviews`, `notifications`, `reports`, `settings` |

Notable constraints baked into the schema itself (not just app-level validation): `role IN ('customer','seller','admin')`, `conversations.status IN ('waiting','active','resolved')`, `orders.payment_status IN ('unpaid','proof_submitted','confirmed')`, a `messages.message_type` check (`text` / `order_card` / `image` / `system`), a `user_follows` self-follow guard (`follower_user_id != followed_user_id`), and `UNIQUE` pairs preventing duplicate likes, duplicate follows, and more than one review per customer per café/product.

---

## <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/table-cells.svg" width="22" height="22" align="center" /> Entity-Relationship Diagram (ERD)

```mermaid
erDiagram
    USERS ||--o{ CAFES : owns
    USERS ||--o{ POSTS : authors
    USERS ||--o{ USER_FOLLOWS : follows
    USERS ||--o{ FOLLOWS : follows_cafe
    USERS ||--o{ CONVERSATIONS : starts
    USERS ||--o{ ORDERS : places
    USERS ||--o{ NOTIFICATIONS : receives
    USERS ||--o{ REPORTS : files

    CAFES ||--o{ PRODUCTS : sells
    CAFES ||--o{ POSTS : "posts as"
    CAFES ||--o{ CONVERSATIONS : receives
    CAFES ||--o{ ORDERS : fulfills
    CAFES ||--o{ CAFE_REVIEWS : reviewed_by

    PRODUCTS ||--o{ PRODUCT_SIZES : has
    PRODUCTS ||--o{ PRODUCT_ADDONS : has
    PRODUCTS ||--o{ PRODUCT_REVIEWS : reviewed_by
    PRODUCTS ||--o{ PRODUCT_LIKES : liked_by
    PRODUCTS ||--o{ ORDER_ITEMS : ordered_as

    POSTS ||--o{ POST_IMAGES : has
    POSTS ||--o{ POST_LIKES : liked_by
    POSTS ||--o{ POST_COMMENTS : has

    CONVERSATIONS ||--o{ MESSAGES : contains
    CONVERSATIONS ||--o{ ORDERS : produces

    ORDERS ||--o{ ORDER_ITEMS : contains
    ORDER_ITEMS ||--o{ ORDER_ITEM_ADDONS : has
    ORDER_STATUSES ||--o{ ORDERS : tracks
    PRODUCT_ADDONS ||--o{ ORDER_ITEM_ADDONS : applied_as

    USERS {
        int user_id PK
        string role
        string full_name
        string email
        string password_hash
        boolean is_suspended
        boolean email_verified
        string bio
        string avatar_url
        timestamp created_at
    }

    CAFES {
        int cafe_id PK
        int owner_user_id FK
        string cafe_name
        string address
        numeric latitude
        numeric longitude
        boolean is_verified
    }

    PRODUCTS {
        int product_id PK
        int cafe_id FK
        string product_name
        numeric base_price
        boolean is_available
        boolean is_deleted
    }

    PRODUCT_SIZES {
        int size_id PK
        int product_id FK
        string size_label
        numeric price_addon
    }

    PRODUCT_ADDONS {
        int addon_id PK
        int product_id FK
        string addon_label
        numeric addon_price
    }

    POSTS {
        int post_id PK
        int author_user_id FK
        int cafe_id FK
        int tagged_cafe_id FK
        int product_id FK
        string visibility
        text caption
        boolean is_deleted
    }

    POST_IMAGES {
        int post_image_id PK
        int post_id FK
        string image_url
        int position
    }

    POST_LIKES {
        int like_id PK
        int post_id FK
        int user_id FK
    }

    POST_COMMENTS {
        int comment_id PK
        int post_id FK
        int user_id FK
        text comment_text
    }

    FOLLOWS {
        int follow_id PK
        int customer_user_id FK
        int cafe_id FK
    }

    USER_FOLLOWS {
        int user_follow_id PK
        int follower_user_id FK
        int followed_user_id FK
    }

    CONVERSATIONS {
        int conversation_id PK
        int customer_user_id FK
        int cafe_id FK
        int assigned_seller_user_id FK
        string status
        timestamp last_message_at
    }

    MESSAGES {
        int message_id PK
        int conversation_id FK
        int sender_user_id FK
        string message_type
        text body
        int order_id
        string image_url
    }

    ORDER_STATUSES {
        int status_id PK
        string status_label
    }

    ORDERS {
        int order_id PK
        int conversation_id FK
        int customer_user_id FK
        int cafe_id FK
        int status_id FK
        string fulfillment_type
        numeric total_amount
        string payment_status
        string payment_proof_url
    }

    ORDER_ITEMS {
        int order_item_id PK
        int order_id FK
        int product_id FK
        int size_id FK
        int quantity
        numeric line_total
    }

    ORDER_ITEM_ADDONS {
        int order_item_addon_id PK
        int order_item_id FK
        int addon_id FK
        numeric addon_price
    }

    SETTINGS {
        string setting_key PK
        text setting_value
    }

    PRODUCT_REVIEWS {
        int review_id PK
        int product_id FK
        int customer_user_id FK
        int rating
        text review_text
    }

    PRODUCT_LIKES {
        int like_id PK
        int product_id FK
        int user_id FK
    }

    CAFE_REVIEWS {
        int review_id PK
        int cafe_id FK
        int customer_user_id FK
        int rating
        text review_text
    }

    NOTIFICATIONS {
        int notification_id PK
        int user_id FK
        text body
        string link
        boolean is_read
    }

    REPORTS {
        int report_id PK
        int reporter_user_id FK
        string target_type
        int target_id
        string status
    }
```

---

## <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/folder.svg" width="22" height="22" align="center" /> Project Architecture

```text
higoffe/
├── config/
│   ├── Database.php                 # PDO connection (Supabase pooler via env vars or db_credentials.php)
│   ├── db_credentials.example.php   # Committed credentials template — gitignored real file
│   ├── GoogleOAuth.php              # Google sign-in/sign-up flow
│   ├── IdGenerator.php              # App-assigned primary keys (MAX(pk)+1 — no SERIAL)
│   ├── Mailer.php                   # Hand-rolled SMTP client (no Composer)
│   ├── PayMongo.php                 # PayMongo API client (checkout, QR, webhook verify)
│   ├── Uploads.php                  # Signed upload-token generation for the R2 worker
│   └── smtp_credentials.example.php / upload_credentials.example.php / paymongo_credentials.example.php
├── models/                          # 22 OOP models — one per entity (Cafe, Product, Post, Conversation,
│                                     #   Message, Order, OrderItem, Follow, UserFollow, Notification,
│                                     #   Report, Settings, Lookup, + review/like variants)
├── includes/
│   ├── header.php / footer.php      # App shell: desktop 3-column layout, mobile bottom nav, Turbo + CSP
│   ├── auth_check.php                # Session guard (redirects to login)
│   ├── components.php                # Shared render helpers (café cards, distance badges, etc.)
│   ├── ui.js                          # Toast system + data-confirm two-tap confirmations
│   ├── rate_limit.php                 # Per-route request throttling
│   ├── location.js                    # Browser geolocation capture (session-only, never persisted)
│   ├── image_upload(_multi)?_field.php / .js   # R2 direct-upload widgets
│   └── mail_helpers.php, tour.js, push_notify.js, post_carousel.js, lightbox.js, password_toggle.js
├── auth/                             # login, register (customer/seller), logout, verify, resend,
│                                      #   Google OAuth callback + role-choice
├── feed/                             # index (home feed), create/delete post, like, comment, permalink
├── cafes/                            # discover, profile (seller setup/edit), public view, geocode
├── menu/                             # product CRUD, product detail view, like
├── chat/                             # inbox, conversation, send/poll/react/delete message, typing,
│                                      #   peer-to-peer chat start
├── queue/                            # seller inquiry queue (index, claim, poll)
├── orders/                           # order card creation, confirm/cancel, status updates, seller
│                                      #   dashboard + polling, PayMongo checkout/QR/webhook/return,
│                                      #   payment-proof submit/confirm, reorder, customer history
├── profile/                          # user profile view/edit (bio, avatar, follower/following counts)
├── reports/                          # content-moderation report submission
├── admin/                            # dashboard, users, cafés, posts, reports, settings, sales report
├── migrations/                       # 19 incremental SQL migrations layered on schema.sql
├── schema.sql                        # Full 23-table base schema + order_statuses seed
├── CODING_STANDARDS.md               # Native-PHP / no-framework coding conventions
├── LOCATION_PLAN.md                  # "Cafés near you" feature design notes
├── TASKS_CHECKLIST.md                # Team QA checklist, module by module
├── TRACKER.md                        # Living build-status log
├── higoffe-summary.md                # Original project concept & planning brief
├── Dockerfile                        # php:8.2-apache + pdo_pgsql, Render-ready (port 10000)
├── README.md                         # This file
└── .gitignore                        # Protects real credentials files
```

---

## <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/cpu-chip.svg" width="22" height="22" align="center" /> Technology Stack

| Component | Technology | Description |
| :--- | :--- | :--- |
| **Language** | PHP 8.2 | Server-side logic with PDO (PHP Data Objects), no Composer |
| **Database** | PostgreSQL (Supabase, Transaction Pooler) | 23-table relational schema, app-assigned IDs |
| **Styling** | Tailwind CSS (CDN) | Warm coffeehouse theme, utility-first responsive UI |
| **Navigation** | Hotwire Turbo 8 (CDN) | SPA-style body swaps without a JS framework |
| **Progress** | NProgress (CDN) | Slim top loading bar wired to Turbo visit events |
| **Maps / Location** | Leaflet.js + plain-SQL Haversine | "Cafés near you" without a paid maps API key |
| **Onboarding** | driver.js | First-time-user product tour |
| **Image Cropping** | Cropper.js | Avatar / logo / cover photo cropping before upload |
| **Media Storage** | Cloudflare R2 + Worker | Signed direct browser-to-R2 uploads (HMAC token, short expiry) |
| **Payments** | PayMongo + manual proof-of-payment | Hosted checkout/QR/webhook, plus GCash/bank screenshot flow |
| **Email** | Hand-rolled SMTP client | Verification emails, no mail library dependency |
| **Auth** | Sessions + Google OAuth | `password_hash`/`password_verify`, role-based access control |
| **Interactivity** | Vanilla JavaScript (AJAX polling) | Chat, queue badges, notifications — no WebSocket server |
| **Architecture** | Modular Native PHP + OOP Models | Database → Models → Module pages, no frameworks |

---

## <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/command-line.svg" width="22" height="22" align="center" /> Installation & Setup

### 1. Clone the Repository
```bash
git clone <this-repo-url>
cd higoffe
```

### 2. Create the Database
Run `schema.sql` in the Supabase SQL editor (or `psql`), then apply every file in `migrations/` **in numeric order** (`001` → `019`) — the base schema alone is not enough; the social-first pivot, soft delete, OAuth, and several other features each depend on their migration having run.

### 3. Configure the Connection
```bash
cp config/db_credentials.example.php config/db_credentials.php
cp config/smtp_credentials.example.php config/smtp_credentials.php
cp config/upload_credentials.example.php config/upload_credentials.php
cp config/paymongo_credentials.example.php config/paymongo_credentials.php
```
Fill in real values in each (all four are gitignored). **Use the Supabase Transaction Pooler** connection (port `6543`), not the direct connection — a handful of concurrent chat/queue-polling tabs will exhaust the direct connection's low connection cap.

### 4. Set Required Environment Variables
```bash
APP_URL=http://localhost:8000   # used in verification emails — never trust the request Host header
```

### 5. Provision Media Storage
Create a Cloudflare R2 bucket, deploy the signed-upload Worker, and set `UPLOAD_WORKER_URL` / `UPLOAD_SIGNING_SECRET` in `config/upload_credentials.php` to match the Worker's deployed values exactly.

### 6. Run the Development Server
```bash
php -S localhost:8000
```
Open `http://localhost:8000` — both customer and seller roles land on `/feed/index.php` first.

### 7. Seeded Reference Data
`order_statuses` is seeded automatically by `schema.sql` with all 7 statuses (`Pending`, `Confirmed`, `Preparing`, `Ready for Pickup`, `Out for Delivery`, `Completed`, `Cancelled`). There are no default login accounts — register a customer and a seller account through the app, then promote a user to `admin` directly in the database for admin-panel access.

---

## <img src="https://raw.githubusercontent.com/tailwindlabs/heroicons/master/optimized/24/outline/check-badge.svg" width="22" height="22" align="center" /> Project Information

- **Project:** Higoffe — Café Social Networking and Chat-Based Ordering Platform
- **Team:** Four-member BSIS student team (final project)
- **Primary Differentiator:** Chat-to-order with an organized seller inquiry queue — *"the only app where discovering a drink socially and getting it made are the same tap."*
- **Status:** See `TRACKER.md` for the current living build status and `TASKS_CHECKLIST.md` for the team QA checklist.

---

## License
This project is developed for academic purposes as a BSIS final project.
