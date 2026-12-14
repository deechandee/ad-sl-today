/**
 * Demo backend for the static portfolio build (`npm run build:demo`).
 *
 * An axios adapter that answers the same `/api/v1` requests as the real API,
 * using sample data kept in the visitor's own browser (localStorage). Nothing
 * is sent anywhere and visitors never see each other's changes.
 */
import { AxiosError } from 'axios';
import seed from './seed-data.json';
import { DEMO_ACCOUNTS } from './demoAccounts';

const DB_KEY = 'adsl_demo_db_v1';
const MAX_DESCRIPTION = 15000;
const ROLE_RANK = { user: 0, moderator: 1, admin_assistant: 2, admin: 3 };

const now = () => new Date().toISOString();
const hoursAgo = (hours) => new Date(Date.now() - hours * 3600_000).toISOString();

function createDb() {
  let id = 0;
  const nextId = () => String((id += 1));
  const stamp = now();
  const account = (name, key, role) => ({
    _id: nextId(),
    name,
    ...DEMO_ACCOUNTS[key],
    role,
    blocked: false,
    phone: null,
    whatsappNumber: null,
    telegramUsername: null,
    createdAt: stamp,
    updatedAt: stamp,
  });
  const users = [account('Demo User', 'user', 'user'), account('Demo Admin', 'admin', 'admin')];
  const categories = seed.categories.map((c) => ({ _id: nextId(), ...c, createdAt: stamp, updatedAt: stamp }));
  const levels = seed.adLevels.map((l) => ({ _id: nextId(), ...l, createdAt: stamp, updatedAt: stamp }));
  const ads = seed.demoAds.map((ad) => ({
    _id: nextId(),
    title: ad.title,
    description: ad.description,
    city: ad.city || null,
    images: ad.images.map((file) => `/uploads/ads/${file}`),
    whatsappNumber: ad.whatsappNumber,
    secondaryPhone: null,
    telegramUsername: null,
    category: categories.find((c) => c.name === ad.category)._id,
    user: users[0]._id,
    status: 'approved',
    rejectionReason: null,
    adLevel: levels.find((l) => l.name === ad.adLevel)._id,
    isFake: false,
    expiresAt: null,
    views: 0,
    likedBy: [],
    hasPendingEdit: false,
    pendingChanges: null,
    createdAt: hoursAgo(ad.hoursAgo),
    updatedAt: hoursAgo(ad.hoursAgo),
  }));
  return { seq: id, users, categories, levels, ads, orders: [], notifications: [] };
}

let db = null;

function load() {
  if (db) return db;
  try {
    db = JSON.parse(localStorage.getItem(DB_KEY));
  } catch {
    db = null;
  }
  db = db || createDb();
  return db;
}

function save() {
  try {
    localStorage.setItem(DB_KEY, JSON.stringify(db));
  } catch {
    // Storage full (many photos) — the demo keeps working from memory.
  }
}

const newId = () => String((db.seq += 1));

class HttpError extends Error {
  constructor(status, message, extra = {}) {
    super(message);
    this.status = status;
    this.data = { message, ...extra };
  }
}

const invalid = (field, message) => new HttpError(400, 'Validation failed', { errors: [{ field, message }] });

function need(list, id, label) {
  const item = list.find((entry) => entry._id === id);
  if (!item) throw new HttpError(404, `${label} not found`);
  return item;
}

function requireRole(user, role = 'user') {
  if (!user) throw new HttpError(401, 'Please log in to continue');
  if (ROLE_RANK[user.role] < ROLE_RANK[role]) throw new HttpError(403, 'You do not have permission to do this');
  return user;
}

// ---------- output shapes (mirror the real API) ----------

function userOut(u) {
  return {
    id: u._id,
    name: u.name,
    email: u.email,
    phone: u.phone,
    whatsappNumber: u.whatsappNumber,
    telegramUsername: u.telegramUsername,
    role: u.role,
    createdAt: u.createdAt,
  };
}

const adminUserOut = (u) => ({ _id: u._id, ...userOut(u), blocked: u.blocked, updatedAt: u.updatedAt });

const categoryRef = (id) => {
  const c = db.categories.find((entry) => entry._id === id);
  return c ? { _id: c._id, name: c.name, slug: c.slug } : null;
};

function boostActive(ad) {
  const level = db.levels.find((l) => l._id === ad.adLevel);
  if (!level || level.priority <= 0) return false;
  return !(level.durationDays && ad.expiresAt && Date.parse(ad.expiresAt) < Date.now());
}

function adOut(ad, { withUser, withOrder, populatePending } = {}) {
  const owner = db.users.find((u) => u._id === ad.user);
  const order = db.orders.find((o) => o.ad === ad._id);
  let user = ad.user;
  if (withUser) user = owner ? { _id: owner._id, name: owner.name, ...(withUser === 'email' && { email: owner.email }) } : null;
  const pending =
    ad.pendingChanges && populatePending
      ? { ...ad.pendingChanges, category: categoryRef(ad.pendingChanges.category) }
      : ad.pendingChanges;
  return {
    ...ad,
    category: categoryRef(ad.category),
    adLevel: db.levels.find((l) => l._id === ad.adLevel) || null,
    user,
    likes: ad.likedBy.length,
    boostActive: boostActive(ad),
    pendingChanges: pending,
    ...(withOrder && { userCode: order?.userCode ?? null, orderStatus: order?.status ?? null }),
  };
}

const newestFirst = (a, b) => b.createdAt.localeCompare(a.createdAt);

// ---------- input helpers ----------

function fileToDataUrl(file) {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(reader.result);
    reader.onerror = () => reject(new HttpError(400, 'Image upload failed. Please try again.'));
    reader.readAsDataURL(file);
  });
}

async function readForm(data) {
  if (!(data instanceof FormData)) return { fields: data, images: [] };
  const fields = {};
  const files = [];
  for (const [key, value] of data.entries()) {
    if (value instanceof File) files.push(value);
    else fields[key] = value;
  }
  if (files.length > 3) throw new HttpError(400, 'Maximum 3 images allowed.');
  return { fields, images: await Promise.all(files.map(fileToDataUrl)) };
}

const text = (value) => (typeof value === 'string' ? value.trim() : '');
const digits = (value) => text(value).replace(/\D/g, '').length;

function adFields(body) {
  const fields = {
    title: text(body.title),
    description: text(body.description).replace(/\r\n/g, '\n'),
    city: text(body.city) || null,
    whatsappNumber: text(body.whatsappNumber),
    secondaryPhone: text(body.secondaryPhone) || null,
    telegramUsername: text(body.telegramUsername) || null,
    category: body.category,
  };
  if (!fields.title || fields.title.length > 120) throw invalid('title', 'Title is required (up to 120 characters)');
  if (!fields.description || fields.description.length > MAX_DESCRIPTION) {
    throw invalid('description', `Description is required (up to ${MAX_DESCRIPTION} characters)`);
  }
  if (digits(fields.whatsappNumber) < 9) throw invalid('whatsappNumber', 'Please enter a valid WhatsApp number');
  if (fields.secondaryPhone && digits(fields.secondaryPhone) < 9) {
    throw invalid('secondaryPhone', 'Please enter a valid second phone number');
  }
  need(db.categories, fields.category, 'Category');
  return fields;
}

function notify(type, user, message, adId) {
  db.notifications.unshift({ _id: newId(), user, type, message, read: false, relatedAdId: adId, createdAt: now() });
}

const expiryFor = (level) =>
  level?.durationDays ? new Date(Date.now() + level.durationDays * 86400_000).toISOString() : null;

// ---------- routes ----------

const routes = [];
const route = (method, pattern, handler) => {
  const regex = new RegExp(`^${pattern.replace(/:\w+/g, '([^/]+)')}$`);
  routes.push({ method, regex, handler });
};

// auth
route('post', '/auth/register', ({ body }) => {
  const email = text(body.email).toLowerCase();
  if (!text(body.name)) throw invalid('name', 'Name is required');
  if (!email.includes('@')) throw invalid('email', 'A valid email is required');
  if (String(body.password || '').length < 6) throw invalid('password', 'Password must be at least 6 characters long');
  if (db.users.some((u) => u.email === email)) throw new HttpError(409, 'An account with this email already exists');
  const user = {
    _id: newId(), name: text(body.name), email, password: body.password, role: 'user', blocked: false,
    phone: null, whatsappNumber: null, telegramUsername: null, createdAt: now(), updatedAt: now(),
  };
  db.users.push(user);
  return [201, { token: `demo-${user._id}`, user: userOut(user) }];
});

route('post', '/auth/login', ({ body }) => {
  const user = db.users.find((u) => u.email === text(body.email).toLowerCase() && u.password === body.password);
  if (!user) throw new HttpError(401, 'Invalid email or password');
  if (user.blocked) throw new HttpError(403, 'Your account has been blocked. Please contact support.');
  return { token: `demo-${user._id}`, user: userOut(user) };
});

route('get', '/auth/me', ({ user }) => ({ user: userOut(requireRole(user)) }));

route('patch', '/auth/me', ({ user, body }) => {
  requireRole(user);
  for (const key of ['name', 'phone', 'whatsappNumber', 'telegramUsername']) {
    if (body[key] !== undefined) user[key] = text(body[key]) || (key === 'name' ? user.name : null);
  }
  return { message: 'Profile updated', user: userOut(user) };
});

route('patch', '/auth/me/password', ({ user, body }) => {
  requireRole(user);
  if (body.currentPassword !== user.password) throw new HttpError(400, 'Current password is incorrect');
  if (String(body.newPassword || '').length < 6) throw invalid('newPassword', 'Password must be at least 6 characters long');
  user.password = body.newPassword;
  return { message: 'Password updated' };
});

route('get', '/auth/admin/users', ({ user, query }) => {
  requireRole(user, 'admin_assistant');
  const search = text(query.search).toLowerCase();
  const all = db.users.filter((u) => !search || `${u.name} ${u.email}`.toLowerCase().includes(search));
  const page = Number(query.page) || 1;
  const limit = Number(query.limit) || 20;
  return {
    users: all.slice((page - 1) * limit, page * limit).map(adminUserOut),
    pagination: { total: all.length, page, limit, pages: Math.ceil(all.length / limit) },
  };
});

route('post', '/auth/admin/users', ({ user, body }) => {
  requireRole(user, 'admin_assistant');
  const email = text(body.email).toLowerCase();
  if (db.users.some((u) => u.email === email)) throw new HttpError(409, 'An account with this email already exists');
  const created = {
    _id: newId(), name: text(body.name), email, password: body.password, blocked: false,
    role: (user.role === 'admin' && body.role) || 'user',
    phone: null, whatsappNumber: null, telegramUsername: null, createdAt: now(), updatedAt: now(),
  };
  db.users.push(created);
  return [201, { message: 'User created', user: adminUserOut(created) }];
});

route('patch', '/auth/admin/users/:id', ({ user, body, params }) => {
  requireRole(user, 'admin_assistant');
  const target = need(db.users, params[0], 'User');
  if (text(body.name)) target.name = text(body.name);
  if (text(body.email)) target.email = text(body.email).toLowerCase();
  if (body.phone !== undefined) target.phone = text(body.phone) || null;
  if (body.role && user.role === 'admin' && target !== user) target.role = body.role;
  return { message: 'User updated', user: adminUserOut(target) };
});

route('patch', '/auth/admin/users/:id/block', ({ user, body, params }) => {
  requireRole(user, 'admin_assistant');
  const target = need(db.users, params[0], 'User');
  if (target === user) throw new HttpError(403, 'You cannot block your own account');
  target.blocked = Boolean(body.blocked);
  return { message: 'User updated', user: adminUserOut(target) };
});

route('delete', '/auth/admin/users/:id', ({ user, params }) => {
  requireRole(user, 'admin');
  if (params[0] === user._id) throw new HttpError(403, 'You cannot delete your own account');
  need(db.users, params[0], 'User');
  db.users = db.users.filter((u) => u._id !== params[0]);
  return { message: 'User deleted' };
});

// categories
route('get', '/categories', () => ({ categories: [...db.categories].sort((a, b) => a.name.localeCompare(b.name)) }));

route('post', '/categories', ({ user, body }) => {
  requireRole(user, 'admin_assistant');
  const name = text(body.name);
  if (!name) throw invalid('name', 'Category name is required');
  if (db.categories.some((c) => c.name.toLowerCase() === name.toLowerCase())) {
    throw new HttpError(409, 'Category already exists');
  }
  const id = newId();
  const slug = name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || `category-${id}`;
  const category = { _id: id, name, slug, createdAt: now(), updatedAt: now() };
  db.categories.push(category);
  return [201, { message: 'Category created', category }];
});

route('delete', '/categories/:id', ({ user, params, query }) => {
  requireRole(user, 'admin');
  need(db.categories, params[0], 'Category');
  const used = db.ads.filter((ad) => ad.category === params[0]);
  if (used.length) {
    if (!query.reassignTo || query.reassignTo === params[0]) {
      throw new HttpError(400, `This category has ${used.length} ad(s). Choose a replacement category to move them into before deleting.`, { adsCount: used.length });
    }
    need(db.categories, query.reassignTo, 'Replacement category');
    used.forEach((ad) => { ad.category = query.reassignTo; });
  }
  db.categories = db.categories.filter((c) => c._id !== params[0]);
  return { message: 'Category deleted' };
});

// ad levels
const byPriority = (a, b) => a.priority - b.priority;
route('get', '/ad-levels', () => ({ levels: db.levels.filter((l) => l.isActive).sort(byPriority) }));
route('get', '/ad-levels/admin/all', ({ user }) => {
  requireRole(user, 'admin_assistant');
  return { levels: [...db.levels].sort(byPriority) };
});

function levelFields(body) {
  const fields = {};
  if (body.name !== undefined) fields.name = text(body.name);
  if (body.price !== undefined) fields.price = Number(body.price) || 0;
  if (body.durationDays !== undefined) fields.durationDays = Number(body.durationDays) || null;
  if (body.priority !== undefined && body.priority !== '') fields.priority = Number(body.priority) || 0;
  if (body.isActive !== undefined) fields.isActive = body.isActive === true || body.isActive === 'true';
  return fields;
}

route('post', '/ad-levels', ({ user, body }) => {
  requireRole(user, 'admin_assistant');
  if (!text(body.name)) throw invalid('name', 'Name is required');
  const level = {
    _id: newId(), price: 0, durationDays: null, priority: 0, isActive: true,
    ...levelFields(body), createdAt: now(), updatedAt: now(),
  };
  db.levels.push(level);
  return [201, { message: 'Ad level created', level }];
});

route('patch', '/ad-levels/:id', ({ user, body, params }) => {
  requireRole(user, 'admin_assistant');
  const level = Object.assign(need(db.levels, params[0], 'Ad level'), levelFields(body), { updatedAt: now() });
  return { message: 'Ad level updated', level };
});

route('delete', '/ad-levels/:id', ({ user, params }) => {
  requireRole(user, 'admin');
  const level = need(db.levels, params[0], 'Ad level');
  if (db.ads.some((ad) => ad.adLevel === level._id)) {
    level.isActive = false;
    return { message: 'Ad level is in use by existing ads — deactivated instead of deleted', deactivated: true };
  }
  db.levels = db.levels.filter((l) => l !== level);
  return { message: 'Ad level deleted' };
});

// ads (fixed paths before /ads/:id)
route('get', '/ads', ({ query }) => {
  const words = text(query.search).toLowerCase().split(/\s+/).filter(Boolean);
  const city = text(query.city).toLowerCase();
  const matches = db.ads
    .filter((ad) => ad.status === 'approved')
    .filter((ad) => !query.category || ad.category === query.category)
    .filter((ad) => !city || (ad.city || '').toLowerCase().includes(city))
    .filter((ad) => !words.length || words.some((w) => `${ad.title} ${ad.description}`.toLowerCase().includes(w)))
    .sort(newestFirst)
    .sort((a, b) => Number(boostActive(b)) - Number(boostActive(a)));
  const page = Number(query.page) || 1;
  const limit = Math.min(Number(query.limit) || 20, 100);
  return {
    ads: matches.slice((page - 1) * limit, page * limit).map((ad) => adOut(ad)),
    pagination: { total: matches.length, page, limit, pages: Math.ceil(matches.length / limit) },
  };
});

const own = (user) => db.ads.filter((ad) => ad.user === requireRole(user)._id).sort(newestFirst);

route('get', '/ads/mine', ({ user }) => ({ ads: own(user).map((ad) => adOut(ad, { withOrder: true })) }));

route('get', '/ads/mine/stats', ({ user }) => {
  const ads = own(user);
  return {
    totalAds: ads.length,
    totalApproved: ads.filter((a) => a.status === 'approved').length,
    totalViews: ads.reduce((sum, a) => sum + a.views, 0),
    totalLikes: ads.reduce((sum, a) => sum + a.likedBy.length, 0),
    pendingApprovalCount: ads.filter((a) => a.status === 'pending_payment').length,
    pendingEditCount: ads.filter((a) => a.hasPendingEdit).length,
  };
});

route('get', '/ads/mine/:id', ({ user, params }) => {
  const ad = need(own(user), params[0], 'Ad');
  return { ad: adOut(ad, { populatePending: true }) };
});

route('get', '/ads/admin/all', ({ user, query }) => {
  requireRole(user, 'moderator');
  const ads = db.ads.filter((a) => !query.status || a.status === query.status).sort(newestFirst);
  return { ads: ads.map((ad) => adOut(ad, { withUser: 'email', withOrder: true })) };
});

route('get', '/ads/admin/pending-edits', ({ user }) => {
  requireRole(user, 'moderator');
  const ads = db.ads.filter((a) => a.hasPendingEdit);
  return { ads: ads.map((ad) => adOut(ad, { withUser: 'email', populatePending: true })) };
});

route('post', '/ads', async ({ user, data }) => {
  requireRole(user);
  const { fields: body, images } = await readForm(data);
  const fields = adFields(body);
  const level = need(db.levels, body.adLevel, 'Ad level');
  const ad = {
    _id: newId(), ...fields, images, user: user._id, status: 'pending_payment', rejectionReason: null,
    adLevel: level._id, isFake: false, expiresAt: null, views: 0, likedBy: [],
    hasPendingEdit: false, pendingChanges: null, createdAt: now(), updatedAt: now(),
  };
  db.ads.push(ad);
  return [201, { message: 'Ad submitted. Please proceed to checkout to complete payment.', ad: adOut(ad) }];
});

route('patch', '/ads/:id/approve', ({ user, params }) => {
  requireRole(user, 'moderator');
  const ad = need(db.ads, params[0], 'Ad');
  Object.assign(ad, { status: 'approved', rejectionReason: null, expiresAt: expiryFor(db.levels.find((l) => l._id === ad.adLevel)) });
  return { message: 'Ad approved', ad: adOut(ad) };
});

route('patch', '/ads/:id/reject', ({ user, body, params }) => {
  requireRole(user, 'moderator');
  if (!text(body.reason)) throw invalid('reason', 'Rejection reason is required');
  const ad = need(db.ads, params[0], 'Ad');
  Object.assign(ad, { status: 'rejected', rejectionReason: text(body.reason) });
  return { message: 'Ad rejected', ad: adOut(ad) };
});

route('patch', '/ads/:id/admin', ({ user, body, params }) => {
  requireRole(user, 'moderator');
  const ad = need(db.ads, params[0], 'Ad');
  for (const key of ['title', 'description', 'city', 'whatsappNumber', 'secondaryPhone', 'telegramUsername', 'category', 'adLevel']) {
    if (body[key] !== undefined) ad[key] = text(body[key]) || null;
  }
  if (body.isFake !== undefined) ad.isFake = Boolean(body.isFake);
  return { message: 'Ad updated', ad: adOut(ad) };
});

route('patch', '/ads/:id/admin/images/remove', ({ user, body, params }) => {
  requireRole(user, 'moderator');
  const ad = need(db.ads, params[0], 'Ad');
  ad.images = ad.images.filter((image) => image !== body.image);
  return { message: 'Image removed', ad: adOut(ad) };
});

route('patch', '/ads/:id/like', ({ user, params }) => {
  requireRole(user);
  const ad = need(db.ads, params[0], 'Ad');
  const liked = !ad.likedBy.includes(user._id);
  ad.likedBy = liked ? [...ad.likedBy, user._id] : ad.likedBy.filter((id) => id !== user._id);
  return { message: liked ? 'Ad liked' : 'Ad unliked', liked, likes: ad.likedBy.length };
});

route('post', '/ads/:id/edit-request', async ({ user, data, params }) => {
  requireRole(user);
  const ad = need(own(user), params[0], 'Ad');
  const { fields: body, images } = await readForm(data);
  const fields = adFields(body);
  const kept = JSON.parse(body.existingImages || '[]').filter((image) => ad.images.includes(image));
  const final = [...kept, ...images];
  if (final.length > 3) throw new HttpError(400, 'Maximum 3 images allowed.');
  if (ad.status === 'approved') {
    ad.pendingChanges = { ...fields, images: final, submittedAt: now() };
    ad.hasPendingEdit = true;
    notify('edit_submitted', null, `${user.name} submitted an edit for ad "${ad.title}"`, ad._id);
    return { message: 'Edit submitted for review', ad: adOut(ad) };
  }
  Object.assign(ad, fields, { images: final, updatedAt: now() });
  return { message: 'Ad updated', ad: adOut(ad) };
});

function pendingAd(params) {
  const ad = need(db.ads, params[0], 'Ad');
  if (!ad.hasPendingEdit) throw new HttpError(404, 'No pending edit found for this ad');
  return ad;
}

route('patch', '/ads/:id/edit-request/approve', ({ user, params }) => {
  requireRole(user, 'moderator');
  const ad = pendingAd(params);
  const changes = { ...ad.pendingChanges };
  delete changes.submittedAt;
  Object.assign(ad, changes, { pendingChanges: null, hasPendingEdit: false, updatedAt: now() });
  notify('edit_approved', ad.user, 'ඔබගේ දැන්වීමට කළ වෙනස්කම් අනුමත කරන ලදී.', ad._id);
  return { message: 'Edit approved', ad: adOut(ad) };
});

route('patch', '/ads/:id/edit-request/reject', ({ user, params }) => {
  requireRole(user, 'moderator');
  const ad = pendingAd(params);
  Object.assign(ad, { pendingChanges: null, hasPendingEdit: false });
  notify('edit_rejected', ad.user, 'ඔබගේ දැන්වීමට කළ වෙනස්කම් ප්‍රතික්ෂේප කරන ලදී.', ad._id);
  return { message: 'Edit rejected', ad: adOut(ad) };
});

route('delete', '/ads/:id', ({ user, params }) => {
  requireRole(user);
  const ad = need(db.ads, params[0], 'Ad');
  if (ad.user !== user._id && user.role !== 'admin') {
    throw new HttpError(403, 'You do not have permission to delete this ad');
  }
  db.ads = db.ads.filter((a) => a !== ad);
  db.orders = db.orders.filter((o) => o.ad !== ad._id);
  return { message: 'Ad deleted' };
});

route('get', '/ads/:id', ({ params }) => {
  const ad = need(db.ads.filter((a) => a.status === 'approved'), params[0], 'Ad');
  ad.views += 1;
  return { ad: adOut(ad, { withUser: true }) };
});

// checkout
route('get', '/checkout/admin/all', ({ user }) => {
  requireRole(user, 'admin_assistant');
  const orders = [...db.orders].sort(newestFirst).map((order) => {
    const ad = db.ads.find((a) => a._id === order.ad);
    const owner = db.users.find((u) => u._id === order.user);
    return {
      ...order,
      ad: ad ? { _id: ad._id, title: ad.title, status: ad.status } : null,
      user: owner ? { _id: owner._id, name: owner.name, email: owner.email } : null,
    };
  });
  return { orders };
});

route('patch', '/checkout/:id/confirm', ({ user, params }) => {
  requireRole(user, 'admin_assistant');
  const order = Object.assign(need(db.orders, params[0], 'Order'), { status: 'confirmed', updatedAt: now() });
  return { message: 'Payment confirmed', order };
});

route('post', '/checkout', ({ user, body }) => {
  const ad = need(own(user), String(body.adId), 'Ad');
  let order = db.orders.find((o) => o.ad === ad._id);
  if (order) return { message: 'Checkout already started for this ad', order };
  const level = db.levels.find((l) => l._id === ad.adLevel);
  const alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
  const code = Array.from({ length: 6 }, () => alphabet[Math.floor(Math.random() * alphabet.length)]).join('');
  order = {
    _id: newId(), ad: ad._id, user: user._id, userCode: `ADSL-${code}`, adLevelName: level.name,
    price: level.price, status: 'pending_payment', createdAt: now(), updatedAt: now(),
  };
  db.orders.push(order);
  return [201, { message: 'Checkout created.', order }];
});

route('get', '/checkout/:adId', ({ user, params }) => {
  requireRole(user);
  const order = db.orders.find((o) => o.ad === params[0] && o.user === user._id);
  if (!order) throw new HttpError(404, 'No checkout found for this ad');
  const ad = db.ads.find((a) => a._id === params[0]);
  return { order: { ...order, ad: ad && adOut(ad) } };
});

// notifications
const visibleTo = (user) =>
  db.notifications.filter((n) => n.user === user._id || (user.role === 'admin' && n.user === null));

const notificationOut = (n) => {
  const ad = db.ads.find((a) => a._id === n.relatedAdId);
  return { ...n, relatedAdId: ad ? { _id: ad._id, title: ad.title } : n.relatedAdId };
};

route('get', '/notifications', ({ user }) => ({ notifications: visibleTo(requireRole(user)).map(notificationOut) }));
route('get', '/notifications/unread-count', ({ user }) => ({ count: visibleTo(requireRole(user)).filter((n) => !n.read).length }));
route('patch', '/notifications/read-all', ({ user }) => {
  visibleTo(requireRole(user)).forEach((n) => { n.read = true; });
  return { message: 'All notifications marked as read' };
});
route('patch', '/notifications/:id/read', ({ user, params }) => {
  const notification = need(visibleTo(requireRole(user)), params[0], 'Notification');
  notification.read = true;
  return { message: 'Marked as read', notification };
});

// ---------- adapter ----------

export default async function demoAdapter(config) {
  load();
  const method = (config.method || 'get').toLowerCase();
  const path = config.url.replace(config.baseURL || '', '').split('?')[0];
  const token = localStorage.getItem('adsl_token') || '';
  const user = db.users.find((u) => `demo-${u._id}` === token && !u.blocked) || null;
  const body = typeof config.data === 'string' && config.data ? JSON.parse(config.data) : config.data || {};
  const response = { config, headers: {}, request: {} };

  try {
    const match = routes.find((r) => r.method === method && r.regex.test(path));
    if (!match) throw new HttpError(404, 'Not found');
    const params = path.match(match.regex).slice(1);
    const result = await match.handler({ user, body, data: config.data, query: config.params || {}, params });
    const [status, data] = Array.isArray(result) ? result : [200, result];
    save();
    // Hand out a copy so the UI can never mutate the stored records.
    return { ...response, status, data: JSON.parse(JSON.stringify(data)) };
  } catch (error) {
    const status = error.status || 500;
    const data = error.data || { message: 'Something went wrong in the demo' };
    throw new AxiosError(data.message, 'ERR_BAD_REQUEST', config, {}, { ...response, status, data });
  }
}
