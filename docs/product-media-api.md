# Product Media API Contract

This document defines the backend API contract for multi-image and video product media (`product_media`), shared by the admin dashboard and public storefront/mobile clients.

---

## Configuration & Limits (`config/products.php`)

- **Allowed image formats:** `jpg`, `jpeg`, `png`, `webp` (`image/jpeg`, `image/png`, `image/webp` verified via `finfo`). `svg` and `gif` are rejected.
- **Max image size:** `5 MB` (`5120 KB`) per file.
- **Allowed video formats:** `mp4`, `webm` (`video/mp4`, `video/webm` verified via `finfo`).
- **Max video size:** `50 MB` (`51200 KB`) per file.
- **Per-request upload batch limit:** `1` to `10` files (`files[]`).
- **Per-product quotas:** Max `10` images and `3` videos per product.
- **Storage path:** Random UUID filenames under `public` disk `products/{product_id}/{uuid}.{ext}` (never client filenames).
- **Video poster thumbnails:** Extracted asynchronously via `ffmpeg` when installed; otherwise `thumbnail_url` / `thumbnail` is `null` and the frontend falls back to a play-icon placeholder.

### Required PHP & Nginx Settings

Current observed local PHP settings are too small for 50 MB video uploads (`/etc/php/8.5/fpm/php.ini`: `upload_max_filesize = 2M`, `post_max_size = 8M`; `/etc/php/8.5/cli/php.ini`: `upload_max_filesize = 10M`, `post_max_size = 10M`; Nginx default `client_max_body_size` is `1m`).

Recommended production values (supports a single 50 MB video and worst-case 10-file batches with up to 3 videos + 7 images):

- `php.ini` (`fpm` & `cli`):
  ```ini
  upload_max_filesize = 64M
  post_max_size = 256M
  max_file_uploads = 20
  ```
- Nginx (`server` / `location` block):
  ```nginx
  client_max_body_size 256M;
  ```

---

## Admin API (`/api/admin/...`)

All endpoints require `auth:sanctum` and `is_admin` middleware (Bearer token), matching existing `/api/admin/*` routes. Send `Accept-Language: ar` or `Accept-Language: en` for localized validation errors (`422`).

### 1. Get Product Detail
`GET /api/admin/products/{id}`

Keeps all existing fields including `image_url`, and adds `media` ordered by `sort_order`:

```json
{
  "data": {
    "id": 12,
    "name_ar": "سيروم مرطب",
    "name_en": "Hydrating Serum",
    "image_url": "https://api.safsafah.com/storage/products/12/a1b2c3.jpg",
    "media": [
      {
        "id": 101,
        "type": "image",
        "url": "https://api.safsafah.com/storage/products/12/a1b2c3.jpg",
        "thumbnail_url": null,
        "alt_ar": "العبوة من الأمام",
        "alt_en": "Front bottle view",
        "sort_order": 0,
        "is_primary": true,
        "mime": "image/jpeg",
        "size_bytes": 184320
      },
      {
        "id": 102,
        "type": "video",
        "url": "https://api.safsafah.com/storage/products/12/d4e5f6.mp4",
        "thumbnail_url": null,
        "alt_ar": "فيديو طريقة الاستخدام",
        "alt_en": "How to apply video",
        "sort_order": 1,
        "is_primary": false,
        "mime": "video/mp4",
        "size_bytes": 4194304
      }
    ]
  }
}
```

### 2. Legacy Single-Image Product Create / Update
- `POST /api/admin/products` (multipart/form-data, optional `image` file)
- `PUT /api/admin/products/{id}` (multipart/form-data, optional `image` file)

When `image` is sent (`jpg`, `jpeg`, `png`, `webp`, max `5 MB`), creates or replaces the primary `product_media` image row and keeps `products.image` in sync.

### 3. Upload Product Media Batch
`POST /api/admin/products/{id}/media`

- **Content-Type:** `multipart/form-data`
- **Body:**
  - `files[]` (required, 1–10 files: images or videos)
  - `alt_ar[]` (optional string array indexed by upload order, max 255 chars each)
  - `alt_en[]` (optional string array indexed by upload order, max 255 chars each)
- **Behavior:**
  - New items are appended at the end (`sort_order` increments after existing max).
  - If the product has no primary image yet, the first uploaded image automatically becomes `is_primary = true` and updates `products.image`.
  - Videos can never become primary.
- **Response (`201 Created`):**
  ```json
  {
    "data": [
      {
        "id": 103,
        "type": "image",
        "url": "https://api.safsafah.com/storage/products/12/f9e8d7.webp",
        "thumbnail_url": null,
        "alt_ar": "تفاصيل المنتج",
        "alt_en": "Product texture",
        "sort_order": 2,
        "is_primary": false,
        "mime": "image/webp",
        "size_bytes": 95210
      }
    ]
  }
  ```
- **Errors (`422`):** Oversize file, disallowed/spoofed MIME type, >10 files in request, >10 images on product, or >3 videos on product.

### 4. Update Media Metadata
`PATCH /api/admin/products/{id}/media/{mediaId}`

- **Body (JSON):**
  ```json
  {
    "alt_ar": "نص بديل عربي",
    "alt_en": "English alt text"
  }
  ```
- **Response (`200 OK`):** `{ "data": { ...media item... } }` (`404` if media does not belong to product).

### 5. Reorder Product Media
`PUT /api/admin/products/{id}/media/order`

- **Body (JSON):**
  ```json
  {
    "ids": [103, 101, 102]
  }
  ```
- **Validation:** `ids` must match the product's existing media IDs exactly (no missing IDs, no foreign IDs, no duplicates). Rewrites `sort_order` (`0..n-1`) atomically inside a DB transaction.
- **Response (`200 OK`):** `{ "data": [ ...ordered media items... ] }`

### 6. Set Primary Image
`PUT /api/admin/products/{id}/media/{mediaId}/primary`

- Sets the selected image as primary (`is_primary = true`), clears previous primary, and syncs `products.image`.
- **Response (`200 OK`):** `{ "data": { ...media item... } }`
- **Errors:** `422` when target media item is a `video`; `404` when product or media item is not found.

### 7. Delete Media Item
`DELETE /api/admin/products/{id}/media/{mediaId}`

- Deletes the DB row and associated disk file(s) (media file and `thumbnail_path` if present).
- If the deleted item was primary, promotes the next image by `sort_order` and updates `products.image` (or sets `products.image = null` if no images remain).
- **Response:** `204 No Content`.

### 8. Delete Product
`DELETE /api/admin/products/{id}`

- Deletes the product, cascades `product_media` rows, and removes all media and thumbnail files from the `public` disk.

---

## Public API (Website `/api/...` and Mobile `/api/app/...`)

Both `App\Http\Resources\Website\ProductResource` and `App\Http\Resources\App\ProductResource` preserve every existing key (including `image`, which remains the primary image URL) and add:

### List / Card Endpoints
Applies to `GET /api/products`, `GET /api/app/products`, `GET /api/categories/{slug}`, `GET /api/brands/{slug}`, `GET /api/home/*`, `GET /api/app/home*`, `GET /api/wishlist`, `GET /api/app/wishlist`, and nested `order.items[].product`:

- `image`: `string|null` — Primary image URL.
- `images`: `string[]` — Absolute image URLs with the primary image first, followed by remaining images in `sort_order` (videos excluded). Falls back to `[image]` if no `product_media` rows exist and `image` is set, else `[]`.
- `media`: **Omitted** on list/card endpoints.

### Product Show Endpoint
Applies to `GET /api/products/{product}` and `GET /api/app/products/{product}`:

- Keeps all list fields (`image`, `images`, etc.) and includes `media`:
- `media`: `Array<{ type: "image" | "video", url: string, thumbnail: string | null, alt: string | null }>`
  - Index `0` is always the primary image (if the product has one).
  - Remaining images and videos are mixed in `sort_order`.
  - `alt` is chosen from `alt_ar` or `alt_en` based on `Accept-Language` (`ar` vs `en`).
  - Legacy fallback when a product has no `product_media` rows: `[{ "type": "image", "url": image, "thumbnail": null, "alt": null }]` when `image` is set, else `[]`.

```json
{
  "data": {
    "id": 12,
    "nameAr": "سيروم مرطب",
    "nameEn": "Hydrating Serum",
    "image": "https://api.safsafah.com/storage/products/12/a1b2c3.jpg",
    "images": [
      "https://api.safsafah.com/storage/products/12/a1b2c3.jpg",
      "https://api.safsafah.com/storage/products/12/f9e8d7.webp"
    ],
    "media": [
      {
        "type": "image",
        "url": "https://api.safsafah.com/storage/products/12/a1b2c3.jpg",
        "thumbnail": null,
        "alt": "Front bottle view"
      },
      {
        "type": "video",
        "url": "https://api.safsafah.com/storage/products/12/d4e5f6.mp4",
        "thumbnail": null,
        "alt": "How to apply video"
      },
      {
        "type": "image",
        "url": "https://api.safsafah.com/storage/products/12/f9e8d7.webp",
        "thumbnail": null,
        "alt": "Product texture"
      }
    ]
  }
}
```

---

## Google Merchant Feed (`/feeds/google-merchant/{locale}.xml`)

- `g:image_link` remains the primary image from `products.image` (products without a primary image are still skipped).
- Up to `10` non-primary `image` items (in `sort_order`, videos excluded, absolute HTTPS URLs) are output:
  - **XML:** One `<g:additional_image_link>` element per URL. Products with only one image emit no `<g:additional_image_link>` tags.
  - **TSV (`?format=tsv`):** `additional_image_link` column right after `image_link`, containing comma-separated URLs.
