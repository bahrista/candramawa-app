export const isBlank = (v) => String(v ?? '').trim() === '';

/**
 * The server drops blank list items before validating, so an error on "item 1" refers to
 * the cleaned list. This maps a row of the visible list to that cleaned index.
 */
export const cleanedIndex = (list, i) => list.slice(0, i).filter((v) => !isBlank(v)).length;

/** A thread entry with no text and no media is dropped by the server before validating. */
export const isBlankEntry = (e) => isBlank(e.caption) && !(e.media_links ?? []).some((m) => !isBlank(m));
export const cleanedEntryIndex = (list, i) => list.slice(0, i).filter((e) => !isBlankEntry(e)).length;

/** A reference row that is just an empty link box (dropped before saving). */
export const isBlankReference = (r) => r.kind === 'link' && isBlank(r.url);

/** Same idea as cleanedIndex, for the brief's references. */
export const cleanedRefIndex = (list, i) => list.slice(0, i).filter((r) => !isBlankReference(r)).length;

// Puts picked media values (uploads or Drive links) into a media list: blank boxes are filled first,
// then new ones are added, never going past `max`. A single-media type simply replaces its value.
export function addPickedMedia(list, values, max) {
    if (max <= 1) {
        list.splice(0, list.length, values[0]);
        return;
    }
    for (const value of values) {
        const blank = list.findIndex((m) => isBlank(m));
        if (blank !== -1) list[blank] = value;
        else if (list.length < max) list.push(value);
    }
}
