<?php

namespace Themes\Xelga\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Themes\Xelga\Http\Controllers\RespondsWithJson;
use Themes\Xelga\Http\Requests\Panel\ItemActionRequest;
use Themes\Xelga\Http\Requests\Panel\SaveItemRequest;
use Themes\Xelga\Panel\PanelItems;
use Themes\Xelga\Panel\PanelTypes;

/**
 * Add, change, duplicate and delete the panel's saved items, answered in
 * the editor's JSON shape with the item as saved.
 */
class PanelItemController extends Controller
{
    use RespondsWithJson;

    public function __construct(private readonly PanelItems $items)
    {
    }

    public function store(SaveItemRequest $request, string $type): JsonResponse
    {
        [$name, $settings] = $request->item();
        $item = $this->items->create($type, $name, $settings);

        return $this->ok(PanelItems::present($item), 'Added ' . $item->name . '.', 201);
    }

    public function update(SaveItemRequest $request, string $type, int $id): JsonResponse
    {
        $item = $this->found($type, $id);
        if ($item === null) {
            return $this->missing();
        }
        [$name, $settings] = $request->item();
        $this->items->update($item, $name, $settings);

        return $this->ok(PanelItems::present($item), 'Saved ' . $item->name . '.');
    }

    public function duplicate(ItemActionRequest $request, string $type, int $id): JsonResponse
    {
        $item = $this->found($type, $id);
        if ($item === null) {
            return $this->missing();
        }
        $copy = $this->items->duplicate($type, $item);

        return $this->ok(PanelItems::present($copy), 'Duplicated as ' . $copy->name . '.', 201);
    }

    public function destroy(ItemActionRequest $request, string $type, int $id): JsonResponse
    {
        $item = $this->found($type, $id);
        if ($item === null) {
            return $this->missing();
        }
        if ($item->is_default) {
            return $this->fail('The Default cannot be deleted.', 'default', 422);
        }
        $this->items->delete($item);

        return $this->ok(['id' => $id], 'Deleted ' . $item->name . '.');
    }

    private function found(string $type, int $id): ?Model
    {
        return PanelTypes::get($type) !== null ? $this->items->query($type)->find($id) : null;
    }

    private function missing(): JsonResponse
    {
        return $this->fail('This item no longer exists. Reload the page.', 'missing', 404);
    }
}
