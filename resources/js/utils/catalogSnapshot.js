// The loaded part of the catalogue, kept while a title is open so that Back returns to the same card.
let snapshot = null;
let restoredTop = null;

export function saveCatalog(value) {
    snapshot = value;
}

/** Returns the snapshot when the visitor came back to the same history entry, otherwise null. */
export function restoreCatalog() {
    const state = window.history.state;
    // The router writes `scroll` into an entry when it is left by a link; a newly opened entry has none.
    const found = snapshot && state?.scroll && state.position === snapshot.position ? snapshot : null;
    snapshot = null;
    restoredTop = found ? found.top : null;
    return found;
}

/** Scroll position for the router, given out once. */
export function takeCatalogTop() {
    const top = restoredTop ?? 0;
    restoredTop = null;
    return top;
}
