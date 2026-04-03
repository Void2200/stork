-- Add cash_received and change_amount columns to sales table
ALTER TABLE sales 
ADD COLUMN cash_received DECIMAL(10,2) DEFAULT 0 AFTER notes,
ADD COLUMN change_amount DECIMAL(10,2) DEFAULT 0 AFTER cash_received;
