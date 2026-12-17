// A select can only post a value it lists. An address saved with a place the lists do not have (an
// older spelling of a city, an import) would lose that place, and every one under it, on a save
// that changed nothing. So the saved place is added to its list as a choice of its own. It has no
// id, since the lists have nothing under it to load.
export function withSaved(places, saved) {
    if (!saved || places.some((place) => place.name === saved)) return places;
    return [...places, { id: '', name: saved }];
}
