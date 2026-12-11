# CanteenHub - Development Tasks

## ✅ Done (Worth Doing Soon)

### 1. Prevent Negative Stock (Race Condition Fix) - **ALREADY DONE**
- **Location**: `OrderController@store` (lines 93-96)
- **Status**: Uses `DB::transaction` with `lockForUpdate()` on menu items
- **Also**: `Order::cancelAndRestock()` exists and restores stock

### 2. Edit and Hide Foods (Staff UI) - **DONE**
- **Backend**: Added `MenuController@update` (PATCH `/staff/menu/{item}`)
- **Frontend**: Added "Edit" button on each Stock card
- **Fields**: name, price, emoji, is_available toggle
- **Logging**: Price changes logged in Audit log (`MENU_ITEM_PRICE_CHANGED`)

### 3. Order Ready Notifications (Student UX) - **DONE**
- **Trigger**: When order status becomes `ready`
- **Features**: Sound alert (Web Audio API), browser notification (Notification API), toast message
- **Auto**: Checks on every order refresh (4s interval)

### 4. Password Reset & Account Management (Admin) - **DONE**
- **API**: `POST /api/password/forgot`, `POST /api/password/reset`, `POST /api/password/change`
- **Admin UI**: Users tab with create/edit/delete/reset-password for staff/admin accounts
- **Features**: Role assignment (student/staff/admin), wallet balance, active/inactive toggle

---

## Good Additions Later

### 5. Admin Pages for Existing Models
- **Models needing admin UI**: `Holiday`, `ImportFile`, `ImportReject`, `WalletTopup`, `VendorSale`
- **Features**: 
  - Closed days management (Holidays)
  - Import management (ImportFile/ImportReject)
  - Wallet top-ups tracking
  - Vendor sales overview
- **Priority**: Medium - admin self-service

### 6. End-of-Day Summary (Admin Dashboard)
- **Metrics**: 
  - Sales by item
  - Sales by vendor
  - Sales by payment method
  - Items that sold out
  - Cancelled orders
- **Feature**: Download button (CSV/PDF)
- **Priority**: Medium - reporting

### 7. Pickup Hours Enforcement (Backend Validation) - **PARTIAL**
- **Current**: Staff sidebar shows 7:00 AM - 5:00 PM
- **Backend**: `OrderController@store` validates pre_order pickup times (7-17) and holidays
- **Missing**: Walk-in order validation

### 8. Favorites & Reorder (Student UX) - **DONE**
- **Feature**: "Order again" button on claimed orders
- **Behavior**: Adds items from past order to cart (respects stock/availability)
- **Priority**: Low - nice to have

---

## Notes
- ✅ Items 1-4 are complete (production blockers resolved)
- Items 5-7 are remaining enhancements for operational efficiency
- Consider tackling in order of priority