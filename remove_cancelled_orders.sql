-- ============================================================
-- Remove Cancelled Orders from the Database
-- Run this in phpMyAdmin > SQL tab, or via MySQL command line
-- ============================================================

-- Step 1: See how many cancelled orders exist before deleting
SELECT COUNT(*) AS cancelled_count FROM orders WHERE status = 'Cancelled';

-- Step 2: Permanently delete all cancelled orders
DELETE FROM orders WHERE status = 'Cancelled';

-- Step 3 (optional): Also add the delivery_date column if not already added
--   (the PHP code does this automatically, but run manually if needed)
ALTER TABLE orders ADD COLUMN IF NOT EXISTS delivery_date DATE NULL;

-- Step 4 (optional): Update the status column comment to remove 'Cancelled'
ALTER TABLE orders 
  MODIFY COLUMN status VARCHAR(40) NOT NULL DEFAULT 'To Pay'
  COMMENT 'Client: To Pay | To Ship | To Receive | Completed | Return/Refund  |  Admin: Pending | Processing | Completed';

-- Done. Cancelled orders have been removed.
