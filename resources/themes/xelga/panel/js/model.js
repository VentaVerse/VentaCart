/* The saved items the page knows (every variable, color scheme and style), and how a reference
   resolves: a missing item means its type's Default; Inherit in a style takes, for a color, the
   field's role in the area's color scheme, and otherwise the type's Default style's pick, then
   the Default variable. */
import { colorCss } from './util.js';

export const INHERIT = 'inherit';
export const isRole = (v) => typeof v === 'string' && v.indexOf('scheme:') === 0;

let B = null;
let C = {};

export function init(boot) {
  B = boot;
  C = boot.catalog;
  Object.keys(B.types).forEach((t) => { if (!C[t]) C[t] = []; });
}

export const boot = () => B;
export const types = () => B.types;
export const type = (t) => B.types[t];
export const isStyle = (t) => !!B.types[t] && B.types[t].store === 'style';
export const isModule = (t) => !!B.types[t] && B.types[t].store === 'module';
export const isSchema = (t) => isStyle(t) || t === 'header' || isModule(t);
/** Every saved module, with its type. */
export const allModules = () => Object.keys(B.types).filter(isModule).flatMap((t) => list(t).map((m) => Object.assign({ type: t }, m)));

/** A field's starting value (as the server's PanelTypes::fieldDefault). */
export function fieldDefault(f) {
  if (f.default !== undefined) return JSON.parse(JSON.stringify(f.default));
  if (f.kind === 'list') return [];
  if (f.kind === 'records') return f.multiple ? [] : null;
  if (f.kind === 'position') return { desktop: { anchor: 'middle_center', x: 0, y: 0 }, tablet: { anchor: 'middle_center', x: 0, y: 0 }, phone: { anchor: 'middle_center', x: 0, y: 0 } };
  if (f.kind === 'effect') return { effect: f.default_effect || 'fade', delay: 0, duration: 600, distance: 40, angle: 0, easing: 'ease' };
  return INHERIT;
}
export function itemDefaults(listField) {
  const out = {};
  (listField.fields || []).forEach((f) => { out[f.key] = fieldDefault(f); });
  if (listField.status) out.status = JSON.parse(JSON.stringify(B.starting.__status || {}));
  return out;
}
export const isPx = (t) => !!B.px[t];
export const isRef = (kind) => !!B.types[kind] && B.types[kind].store !== 'module';
export const roles = () => B.roles;

export function list(t) {
  const out = (C[t] || []).slice();
  if (isPx(t)) return out.sort((a, b) => (a.settings.px - b.settings.px) || (a.id - b.id));
  return out.sort((a, b) => (b.is_default - a.is_default) || (a.id - b.id));
}
export const find = (t, id) => (C[t] || []).find((x) => x.id === +id && id !== '' && id !== null) || null;
export const def = (t) => (C[t] || []).find((x) => x.is_default) || (C[t] || [])[0] || null;
export const pick = (t, ref) => find(t, ref) || def(t);

export function put(t, item) {
  const at = (C[t] || []).findIndex((x) => x.id === item.id);
  if (at >= 0) C[t][at] = item; else C[t].push(item);
}
export function remove(t, id) { C[t] = (C[t] || []).filter((x) => x.id !== id); }

/* style fields */
export function groups(t) { return (B.styles[t] || []).filter((g) => !g.hidden); }
export function allGroups(t) { return B.styles[t] || []; }
export function fields(t) { return [].concat(...allGroups(t).map((g) => g.fields)); }
export function shown(f, v) {
  return (f.when || []).every(([k, op, want]) => {
    const got = v[k];
    const eq = typeof want === 'boolean' ? !!got === want : String(got) === String(want);
    return op === 'is' ? eq : !eq;
  });
}

/* what an Inherit or role pick means right now: an item, or a role key for colors */
export function inherited(t, f, ownId) {
  if (f.kind === 'color') return { role: f.role || 'text' };
  if (isStyle(t)) {
    const d = def(t);
    if (d && d.id !== ownId) {
      const x = d.settings[f.key];
      if (x !== INHERIT && find(f.kind, x)) return { item: find(f.kind, x) };
    }
  }
  return { item: def(f.kind) };
}
/** The item (or role) a style field holds. */
export function resolveField(t, f, value, ownId) {
  if (f.kind === 'color' && isRole(value)) return { role: value.slice(7) };
  if (value === INHERIT || value == null) return inherited(t, f, ownId);
  const x = find(f.kind, value);
  return x ? { item: x } : { item: def(f.kind) };
}

/* the Default scheme's colors */
export function roleColor(role) {
  const sc = def('color_scheme');
  const id = sc ? sc.settings[role] : null;
  const c = pick('color', id);
  return c ? c.settings : null;
}

/* the color a scheme role has in the Default scheme, for the square beside it */
export const R = {
  role: (role) => colorCss(roleColor(role)),
};
