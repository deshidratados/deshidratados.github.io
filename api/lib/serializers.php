<?php
// Convierte filas de MariaDB al mismo formato que devolvía Supabase.
// Así el frontend mantiene los mismos nombres de campo (snake_case).

declare(strict_types=1);

function category_out(array $row)
{
    return [
        'id'         => $row['id'],
        'slug'       => $row['slug'],
        'label'      => $row['label'],
        'sort_order' => (int) $row['sort_order'],
        'created_at' => iso_dt(isset($row['created_at']) ? $row['created_at'] : null),
    ];
}

function presentation_out(array $row)
{
    return [
        'id'         => $row['id'],
        'slug'       => $row['slug'],
        'name'       => $row['name'],
        'sort_order' => (int) $row['sort_order'],
        'created_at' => iso_dt(isset($row['created_at']) ? $row['created_at'] : null),
    ];
}

function product_out(array $row)
{
    $out = [
        'id'          => $row['id'],
        'slug'        => $row['slug'],
        'name'        => $row['name'],
        'category_id' => $row['category_id'],
        'description' => (string) $row['description'],
        'origin'      => (string) $row['origin'],
        'rating'      => (float) $row['rating'],
        'reviews'     => (int) $row['reviews'],
        'badge'       => $row['badge'],
        'image'       => isset($row['image']) ? $row['image'] : null,
        'images'      => json_col(isset($row['images']) ? $row['images'] : null),
        'active'      => (bool) $row['active'],
        'sort_order'  => (int) $row['sort_order'],
        'created_at'  => iso_dt(isset($row['created_at']) ? $row['created_at'] : null),
    ];
    if (array_key_exists('category_label', $row)) {
        $out['categories'] = $row['category_label'] === null
            ? null
            : ['label' => $row['category_label']];
    }
    return $out;
}

function variant_out(array $row)
{
    return [
        'id'              => $row['id'],
        'product_id'      => $row['product_id'],
        'weight'          => (string) $row['weight'],
        'label'           => (string) $row['label'],
        'price'           => (float) $row['price'],
        'presentation_id' => $row['presentation_id'],
        'images'          => json_col(isset($row['images']) ? $row['images'] : null),
    ];
}

function order_out(array $row)
{
    return [
        'id'                => $row['id'],
        'customer_name'     => $row['customer_name'],
        'phone'             => (string) $row['phone'],
        'items'             => json_col(isset($row['items']) ? $row['items'] : null),
        'total'             => (float) $row['total'],
        'status'            => $row['status'],
        'status_updated_at' => iso_dt(isset($row['status_updated_at']) ? $row['status_updated_at'] : null),
        'created_at'        => iso_dt(isset($row['created_at']) ? $row['created_at'] : null),
        'payment_method'    => $row['payment_method'],
        'payment_status'    => $row['payment_status'],
        'payment_ref'       => $row['payment_ref'],
        'payment_url'       => $row['payment_url'],
        'payment_detail'    => json_col_or_null(isset($row['payment_detail']) ? $row['payment_detail'] : null),
        'paid_at'           => iso_dt(isset($row['paid_at']) ? $row['paid_at'] : null),
    ];
}

function review_out(array $row)
{
    $out = [
        'id'         => $row['id'],
        'product_id' => $row['product_id'],
        'author'     => $row['author'],
        'rating'     => (int) $row['rating'],
        'comment'    => (string) $row['comment'],
        'status'     => $row['status'],
        'created_at' => iso_dt(isset($row['created_at']) ? $row['created_at'] : null),
    ];
    if (array_key_exists('product_name', $row)) {
        $out['products'] = $row['product_name'] === null
            ? null
            : ['name' => $row['product_name']];
    }
    return $out;
}

function subscriber_out(array $row)
{
    return [
        'id'         => $row['id'],
        'email'      => $row['email'],
        'source'     => $row['source'],
        'created_at' => iso_dt(isset($row['created_at']) ? $row['created_at'] : null),
    ];
}
