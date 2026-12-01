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

A reference migration that creates the three tables on an empty database is kept with the copy list, for an app that starts fresh. An app that already has these tables converges them with a migration of its own.

## Configuration: config/customers.php

The shape is shared; the values are each app's own.

| Key | Meaning |
|---|---|
| `models.customer`, `models.customer_address`, `models.customer_group` | The app's classes, each extending the base model in `App\Support\Customers\Models`. |
| `models.order` | The app's order class. |
| `routes.enabled`, `routes.prefix`, `routes.middleware`, `routes.name` | Where the customer pages are mounted, and the route name prefix. |
| `guard` | The guard the signed-in admin is read from; null is the default guard. |
| `layout` | The component the pages extend. |
| `views.address_fields`, `views.details_extra`, `views.record_panels`, `views.record_actions` | The app's own partials drawn inside the shared pages; null draws nothing. |
| `per_page.customers`, `per_page.groups` | Page sizes of the two lists. |

`Customers::model('customer')` (and `customer_address`, `customer_group`, `order`) gives the mapped class; the shared code never names an app class.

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

## Searching names

`App\Support\NameSearch::apply($query, $search, $wholeFields, $nameFields)` finds a person by every word typed, in any order, in any of the name columns, while the whole string may match columns such as email or telephone intact.
