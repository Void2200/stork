# Stork POS and Inventory Management System

A comprehensive Point of Sale and Inventory Management System with barcode generation, multi-branch support, and role-based access control.

## Installation

1. **Setup Database**
   - Import the `database.sql` file into your MySQL database
   - Update database credentials in `config.php`

2. **Install Dependencies**
   ```bash
   composer install
   ```

3. **Configure System**
   - Update settings in `config.php` as needed
   - Ensure `uploads/` directory is writable

## Default Login

- **Username:** admin
- **Password:** admin123

## Creating Users

### Method 1: Through the Web Interface (Recommended)

1. **Login as Admin**
   - Go to `http://localhost/stork/login.php`
   - Login with admin credentials

2. **Navigate to User Management**
   - Click on "Users" in the sidebar menu
   - Click "Add User" button

3. **Fill User Information**
   - **Full Name:** Enter the user's full name
   - **Username:** Choose a unique username
   - **Email:** Enter user's email address
   - **Password:** Set a secure password (minimum 8 characters)
   - **Confirm Password:** Re-enter the password
   - **Role:** Select one of the following roles:
     - **Admin:** Full system access
     - **Inventory Clerk:** Manage products and inventory
     - **Cashier:** Process sales transactions
     - **Supplier:** Limited access for supplier-related tasks
   - **Phone:** Optional contact number
   - **Address:** Optional address information

4. **Save User**
   - Click "Create User" button
   - The user will be created and can immediately log in

### Method 2: Direct Database Insert

For advanced users, you can create users directly in the database:

```sql
INSERT INTO users (username, email, password_hash, full_name, role, phone, address) 
VALUES (
    'johndoe', 
    'john@example.com', 
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 
    'John Doe', 
    'cashier', 
    '+1234567890', 
    '123 Main St, City'
);
```

Note: The password hash above is for "password". Use PHP's `password_hash()` function to generate secure hashes.

## User Roles and Permissions

### Admin
- Full system access
- User management
- System settings
- All modules access

### Inventory Clerk
- Add/edit products
- Manage inventory
- Generate barcodes
- View reports

### Cashier
- Process sales
- View products (read-only)
- Print receipts
- Daily sales reports

### Supplier
- View purchase orders
- Update order status
- Limited product access

## Product Management

### Adding Products with Images

1. **Go to Products** → Click "Add Product"
2. **Fill Product Details:**
   - Product Name, Description
   - Barcode (auto-generated or manual)
   - SKU (Stock Keeping Unit)
   - Category and Supplier
   - Cost Price and Selling Price
   - Stock levels

3. **Upload Product Image:**
   - Click "Choose File" under Product Image
   - Select an image file (JPG, PNG, GIF)
   - Preview will appear automatically
   - Maximum file size: 5MB

4. **Save Product**
   - Product is saved with image
   - Barcode is automatically generated
   - Available in POS system

## Barcode Generation

### Automatic Generation
- Barcodes are automatically generated when products are created
- Format: STK + Year + 8-digit product ID
- Example: STK202600000001

### Manual Generation
1. Go to "Barcode Generator" in menu
2. Select product and quantity
3. Choose barcode type (CODE128, EAN13, UPC, QR)
4. Generate and download/print labels

## POS System Features

### Barcode Scanning
- **Manual Entry:** Type barcode in search box
- **Scanner Support:** Connect USB barcode scanner
- **Camera Scanning:** Use device camera (requires camera permissions)

### Processing Sales
1. Add products to cart via search or barcode scan
2. Enter customer information (optional)
3. Apply discounts if needed
4. Select payment method
5. Complete sale and print receipt

## File Structure

```
stork/
├── config.php           # Configuration settings
├── database.php         # Database connection
├── functions.php        # Utility functions
├── database.sql         # Database schema
├── login.php           # Login page
├── dashboard.php       # Main dashboard
├── users.php           # User management
├── products.php        # Product management
├── inventory.php       # Inventory management
├── pos.php             # Point of Sale
├── barcode_generator.php # Barcode generation
├── uploads/            # File uploads
│   ├── products/       # Product images
│   └── barcodes/       # Generated barcodes
└── includes/           # Include files
    └── sidebar.php     # Navigation sidebar
```

## Security Features

- Password hashing with PHP's password_hash()
- Session management with timeout
- CSRF protection
- SQL injection prevention
- File upload validation
- Audit logging for all actions

## Troubleshooting

### Common Issues

1. **Database Connection Error**
   - Check database credentials in `config.php`
   - Ensure MySQL server is running
   - Verify database name matches

2. **File Upload Issues**
   - Ensure `uploads/` directory exists and is writable
   - Check PHP upload limits in php.ini
   - Verify file extension restrictions

3. **Barcode Generation Issues**
   - Install composer dependencies: `composer install`
   - Check GD library is enabled in PHP
   - Verify write permissions for barcode directory

### Getting Help

For support:
1. Check error logs in `logs/error.log`
2. Verify all file permissions
3. Ensure database tables are created correctly
4. Test with default admin account first

## Updates and Maintenance

- Regularly backup database
- Update composer dependencies
- Monitor system logs
- Review user permissions periodically
- Keep product images optimized for web
