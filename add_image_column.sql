-- Add image_url column to products table
-- Run this SQL to add image functionality

ALTER TABLE products ADD COLUMN IF NOT EXISTS image_url VARCHAR(255) NULL;
