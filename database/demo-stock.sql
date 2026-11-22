SELECT s.sku_code, p.name AS product_name, s.sale_unit,
       s.unit_price AS retail_price, bp.unit_price AS wholesale_price,
       f.name AS farm_name, fs.stock_quantity
FROM farm_stocks fs
JOIN farms f ON f.id = fs.farm_id
JOIN skus s ON s.id = fs.sku_id
JOIN products p ON p.id = s.product_id
LEFT JOIN b2b_prices bp ON bp.sku_id = s.id
ORDER BY s.id, f.id;
