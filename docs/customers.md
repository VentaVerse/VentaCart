# Customers and customer groups

The customers module (`App\Support\Customers`) keeps customers, their addresses and customer groups. Its files are shared between apps byte for byte; each app adds its own fields, orders, abilities and usage sources through the seams below. This page describes the shared part. An app documents its own adapters beside its code.

## Tables

Every column below is shared. An app may add columns of its own (a store key, a password); the shared code never reads or writes them.

### customer_groups

| Column | Type | Notes |
|---|---|---|
| id | bigint, primary key | |
| name | string(64) | Unique per the app's scope (see below). |
| description | text, nullable | The writer caps it at 500 characters. |
| is_default | boolean, default false | Exactly one group in each scope is the default. |
| created_at, updated_at | timestamps | |

Group names are unique within the set `CustomerGroup::siblings()` returns: the whole table by default, or the app's own scope (an app whose groups belong to a store scopes them by store). The database index follows the same scope: `unique(name)`, or `unique(scope column, name)`. The writer also compares names without regard to case, so `Resellers` and `resellers` clash on every database.

### customers

| Column | Type | Notes |
|---|---|---|
| id | bigint, primary key | |
| customer_group_id | bigint, nullable | Foreign key to customer_groups, null on delete. A customer with no group buys as the default group. |
| first_name, last_name | string(128) | |
| email | string(255), nullable, indexed | An app may require it and keep it unique in its own rules. |
| telephone | string(32), nullable | |
| enabled | boolean, default true | |
| created_at, updated_at | timestamps | Index on (updated_at, id). |

There is no tax number (TIN) column: an app that needs one keeps it as its own field.

### customer_addresses

| Column | Type | Notes |
|---|---|---|
| id | bigint, primary key | |
| customer_id | bigint | Foreign key to customers. The writer deletes a customer's addresses itself, so a cascade is optional. |
| first_name, last_name, company | string, nullable | |
| address_1, address_2 | text, nullable | |
| barangay, district, city, state | string, nullable | |
| postcode | string(16), nullable | |
| country | string(128), nullable | The country's name. |
| country_code | char(2), nullable | ISO 3166-1 alpha-2. |
| telephone | string(32), nullable | |
| is_default | boolean, default false | A customer with addresses has exactly one default. |
| created_at, updated_at | timestamps | |

### Keys elsewhere

- `orders.customer_group_id`: bigint, nullable, foreign key to customer_groups, null on delete. The group an order was placed under.
- A product limited to customer groups (`customer_group_product.customer_group_id`) restricts the delete, so a product shown to one group never becomes visible to everyone because its group went.

A reference migration that creates the three tables on an empty database is kept with the copy list (`create_customer_tables.reference.php`), for an app that starts fresh: copy it into your own migrations. An app that already has these tables converges them with a migration of its own.

## Configuration: config/customers.php

The shape is shared; the values are each app's own.

| Key | Meaning |
|---|---|
| `models.customer`, `models.customer_address`, `models.customer_group` | The app's classes, each extending the base model in `App\Support\Customers\Models`. |
| `models.order` | The app's order class. |
| `routes.enabled`, `routes.prefix`, `routes.middleware`, `routes.name` | Where the customer pages are mounted, and the route name prefix. |
| `guard` | The guard the signed-in admin is read from; null is the default guard. |
| `layout` | The component the pages extend. |
| `views.address_fields`, `views.details_extra`, `views.record_actions` | The app's own partials drawn inside the shared pages; null draws nothing. |
| `per_page.customers`, `per_page.groups` | Page sizes of the two lists. |

`Customers::model('customer')` (and `customer_address`, `customer_group`, `order`) gives the mapped class; the shared code never names an app class.

`Customers::url('customers.edit', $id)` gives the address of a page by its name without the app's prefix (`routes.name`), `Customers::routeName()` the full route name, and `Customers::hasRoute()` whether it is mounted. The shared views and controllers reach every page through these, never through an app's route names.

## Writing

### CustomerWriter

The one writer of customers and addresses. Who may call it is the calling page's decision.

- `create(array $data)` and `update(Customer $customer, array $data)`: the shared columns, the app's fields and, when sent, `addresses` as a list that replaces the old one. A key that neither the shared rules nor the app's fields declare is refused ("Not allowed.").
- `saveAddress(Customer $customer, ?int $addressId, array $fields)`: adds an address (null id) or changes one of this customer's, keeping its id and filling only the keys sent.
- `deleteAddress(Customer $customer, int $addressId)`: when the default goes, the lowest remaining id becomes the default.
- `makeDefaultAddress(Customer $customer, int $addressId)`.
- `delete(Customer $customer)`: the customer and its addresses go; its orders stay with no customer. A delete that loses a deadlock is retried once, then refused with "Try again." under `customer`.

An address of another customer is "Address not found." under `address`. An address change also moves the customer's `updated_at`.

### CustomerRules

The limits: names 128, email 255, telephone 32, postcode 16, country 128, country_code 2. A new address needs at least one detail. An app's rule for a shared key is added to the shared rules for that key, never in place of them.

### CustomerGroups

The one writer of customer groups.

- `create(array $data)`, `update(CustomerGroup $group, array $data)`: `name`, `description` and `is_default` only. Names are trimmed, 1 to 64 characters and unique within the group's siblings, whatever their case. A blank description is stored empty. The first group among its siblings becomes the default.
- `makeDefault(CustomerGroup $group)`.
- `delete(CustomerGroup $group)`: refused for the default group ("Default is the default group and cannot be deleted.") and for a group in use ("Resellers is used by 2 discounts and 1 customer."). The default can't be switched off; another group is made the default instead.
- `defaultId()` and `forBuyer(?int $groupId)`: a buyer with no group is in the default group; a group that does not exist buys as nobody.
- `actingAs(?Authenticatable $user)` and `asSystem()`: every write needs `customer-groups.edit`. A copy made with `actingAs()` checks that user. Without one, console code and a copy made with `asSystem()` pass, and a write inside a request checks the signed-in user on the configured guard, so a page that forgets to pass its user fails closed.

### CustomerGroupUsage

The registry of everything that names a group. The delete refusal and the lists' use counts both read it. `counts(array $ids)` gives every kind for every group; `refusal($name, $counts)` builds the message, listing the kinds in the order they were registered.

Two kinds of source are shared:

- `ColumnUsage::table($kind, $one, $many, $table, $column = 'customer_group_id')`, or `ColumnUsage::model(...)` with a model map kind instead of a table: rows whose column holds the group id.
- `JsonUsage::table($kind, $one, $many, $table, $columns, $where = [])`: rows holding a JSON list of group ids in any of the columns, counted once per row. Ids stored as numbers or numeric strings both count.

A source on a table that does not exist counts nothing. An app registers at least the shared kinds `discounts`, `visibility`, `customers` and `orders`, in that order, then its own, from its provider:

```php
$this->app->extend(CustomerGroupUsage::class, fn (CustomerGroupUsage $usage) => $usage
    ->register(ColumnUsage::table('discounts', 'discount', 'discounts', 'product_discounts'))
    ->register(ColumnUsage::model('customers', 'customer', 'customers', 'customer')));
```

## Contracts

| Contract | Default | What the app provides |
|---|---|---|
| `Contracts\CustomerAppFields` | `NoAppFields` | Its own customer and address fields: the rules for each, and how they are put on the row. `fillCustomer()` and `fillAddress()` run inside the writer's transaction before the row is saved and may refuse with a ValidationException. |
| `Contracts\CustomerOrders` | `NoCustomerOrders` | `visibleTo($user)` and `forCustomer($customer, $perPage, $page)`: one page of the customer's orders, newest first, as `CustomerOrderRow` values (number, placed at, status and its tone, formatted total, link). No single-store assumption: each app finds the orders its own way. |
| `Contracts\CustomerRecordTabs` | `NoRecordTabs` | `tabs($customer, $mayEdit)`: the app's own tabs on a saved customer's page, after Details, Addresses and Orders, by key, each with a label, a view drawn with `$customer` and `$mayEdit`, and an optional count. A key the page already has is ignored. |
| `Contracts\GroupUsageSource` | none | A kind of thing that names a group, beyond the two shared source classes. |

`CustomersServiceProvider` binds the defaults with `bindIf`, so an app's binding always wins.

## Gate abilities

The shared code asks only these four abilities and never a role, a permission name or a permission table. The app defines them from its own permissions.

| Ability | Grants |
|---|---|
| `customers.view` | Seeing customers. |
| `customers.edit` | Creating, changing and deleting customers and their addresses. |
| `customer-groups.view` | Seeing customer groups. |
| `customer-groups.edit` | Creating, changing, defaulting and deleting customer groups. |

## Events

All fire after commit.

| Event | Fired when | Payload |
|---|---|---|
| `Events\CustomerSaved` | A customer was created or changed, or one of its addresses. | `id`, `created`, `changes`: each shared column that changed as `[before, after]`, and `addresses` as the whole list before and after. The app's own columns are not listed. A write that changes nothing fires nothing. |
| `Events\CustomerDeleted` | A customer was deleted. | `id`. |
| `Events\CustomerGroupsChanged` | One group row was created, updated or deleted; once per changed row. | `groupId`, `change` (created, updated or deleted), `before` and `after` (name, description, is_default; empty on the side with no row), `by` (the acting user or null). |

An app that caches the default group forgets it on `CustomerGroupsChanged`.

## Pages

The pages are mounted by `CustomersServiceProvider` from `Http/routes.php` when `routes.enabled` is on, under `{routes.prefix}/customers`, with `routes.middleware` and every name prefixed with `routes.name`. They are read only through the controllers named here; every form posts to a door that makes one writer call.

| Name | Method and path | What it is |
|---|---|---|
| `customers.index` | GET `customers` | The customer list. |
| `customers.create` | GET `customers/create` | A new customer. |
| `customers.store` | POST `customers` | Adds a customer, then opens it. |
| `customers.edit` | GET `customers/{customer}/edit` | One customer, in tabs: Details, Addresses, Orders, then the app's own. `?tab=` names the open one; a form that came back with errors opens Details. |
| `customers.update` | PUT or PATCH `customers/{customer}` | Saves the posted fields only. |
| `customers.destroy` | DELETE `customers/{customer}` | Deletes the customer and its addresses; its orders stay. |
| `customers.addresses.create` | GET `customers/{customer}/addresses/create` | A new address of the customer. |
| `customers.addresses.store` | POST `customers/{customer}/addresses` | Adds it. |
| `customers.addresses.edit` | GET `customers/{customer}/addresses/{address}/edit` | One address. |
| `customers.addresses.update` | PUT or PATCH `customers/{customer}/addresses/{address}` | Saves the posted fields only, keeping the id. |
| `customers.addresses.destroy` | DELETE `customers/{customer}/addresses/{address}` | Deletes it; the lowest remaining id becomes the default. |
| `customers.addresses.default` | POST `customers/{customer}/addresses/{address}/default` | Makes it the default. |
| `customer-groups.index` | GET `groups` | The customer group list. |
| `customer-groups.create` | GET `groups/create` | A new group. |
| `customer-groups.store` | POST `groups` | Adds a group, then opens it. |
| `customer-groups.edit` | GET `groups/{group}/edit` | One group. |
| `customer-groups.update` | PUT or PATCH `groups/{group}` | Saves it. |
| `customer-groups.destroy` | DELETE `groups/{group}` | Deletes it, unless it is the default or in use. |
| `customer-groups.default` | POST `groups/{group}/default` | Makes it the default. |

An address is always looked up under the customer in its path, so another customer's address is not found (404).

### Who sees what

- The customer pages need `customers.view`; the new customer page, the address pages and every customer door need `customers.edit`.
- The group pages need `customer-groups.view`; the new group page and every group door need `customer-groups.edit`.
- Without the edit ability a page shows its values read only, with no form, no Save, and no default or delete control.
- The Orders tab shows only when the app's `CustomerOrders::visibleTo()` allows the signed-in admin.

### What the forms post

- Customer: `first_name`, `last_name`, `email`, `telephone`, `customer_group_id`, `enabled` (a switch with a hidden 0), and the app's own fields from its `details_extra` partial. Any other key is refused by the writer ("Not allowed."). A field that is not posted is left as stored.
- Address: the fields of the address partial and `is_default`.
- Group: `name`, `description`, and `is_default` only when it is on. An unticked or absent box changes nothing: the default is moved by making another group the default.

A door that saves goes back with the message flashed as `status`; an address door goes back to the customer's Addresses tab. A refusal comes back as validation errors under the writer's own keys: a field, or `customer` or `group` for a delete, which the pages show as a banner.

### Lists

- Customers: `q` (every word in the name, or the whole text in the email or telephone), `group` (a group id, or `none` for customers with no group), `enabled` (`1` or `0`), newest first.
- Groups: `q` (part of the name), the default first, then by name. A column is drawn for each usage kind that a group on the page uses.
- Both: `per_page` picks 20, 50 or 100 rows, or the list's own size from `per_page.customers` and `per_page.groups`.

### Views and the layout

The views live in `resources/views/admin/customers` and are read as `customers::customers.*` and `customers::customer-groups.*`. They use the admin UI kit's parts (`x-ui.*`) and `resources/css/pages/customers.css`.

Each page renders `<x-dynamic-component :component="config('customers.layout')">` with `title`, `line`, `trail` (a list of `[label, url]`), `stamp`, `header` (true: the layout draws the page header) and `styles` (the page's Vite entries, here `resources/css/pages/customers.css`), and the slots `actions`, `banners` and `savebar`. The app's layout component accepts these.

### The app's partials

Each `views.*` key names a view of the app's, or null for none.

| Key | Where it is drawn | Variables |
|---|---|---|
| `address_fields` | The address page's fields, in place of the shared ones (every shared column as plain text). Default follows it. | `$customer`, `$address` (null on a new address) |
| `details_extra` | After the shared details: inside the form's grid, or with `$readonly` true among the read-only rows (`.kv`). | `$customer` (null on a new customer), `$readonly` |
| `record_actions` | First in the header of a saved customer, for every reader; the partial decides who sees what. | `$customer`, `$mayEdit` |

## Searching names

`App\Support\NameSearch::apply($query, $search, $wholeFields, $nameFields)` finds a person by every word typed, in any order, in any of the name columns, while the whole string may match columns such as email or telephone intact.

## Tests

The shared tests in `tests/Feature/Customers` reach the app only through three fixtures that each app writes for itself, at the same paths and with the same class names:

- `Fixtures/CustomerRows.php`: `customer(array $core = [])`, `group(string $name, bool $default = false)`, `order(int $customer, ?int $group, string $total, string $placedAt)`, `discount(int $group)`, `visibility(int $group)` and `customerCount()`, each over the app's own tables.
- `Fixtures/CustomerUser.php`: `make(string $name = 'Juan Dela Cruz')`, an admin holding all four abilities and whatever the app's routes need for them.
- `Fixtures/BuildsCustomerAccess.php`: `customerUser(array $abilities, string $name = 'Maria Santos')`, an admin holding exactly those abilities.

`CustomersParityTest` keeps the shared files free of anything app-specific: no app class, route name, permission or table in the code, and no app route, app class or app partial name in the views and the stylesheet.
