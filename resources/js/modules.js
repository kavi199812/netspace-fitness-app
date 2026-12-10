/*
 * The app's modules. The Main menu is built from this list.
 *
 * To add a module:
 *   1. Add an entry below (status: 'ready' once its page exists).
 *   2. Create its page in resources/js/pages/ and add a <Route> for `path` in App.jsx.
 *   3. Put its API under /api/<module>/... in routes/web.php, inside the
 *      Route::middleware('access') group (so only approved customers can use it).
 *
 * status: 'ready' = tile opens the module, 'soon' = greyed-out "Coming soon" tile.
 * icon: a name from icons.jsx. tint: mint | lilac | peach (the icon square's pastel color).
 * adminOnly: true = only the shop owner sees the tile. Every other tile is for customers only:
 * the shop owner's menu holds nothing but management tools.
 */
export const MODULES = [
    { key: 'food', title: 'Food log', description: 'Meals, calories and macros', icon: 'food', tint: 'peach', path: '/food', status: 'ready' },
    { key: 'scan', title: 'Scan a plate', description: 'AI nutrition from a photo', icon: 'scan', tint: 'lilac', path: '/scan', status: 'ready' },
    { key: 'plan', title: 'Coach plan', description: 'Your weekly schedule', icon: 'plan', tint: 'mint', path: '/plan', status: 'ready' },
    { key: 'body', title: 'Body', description: 'Daily weight and measurements', icon: 'body', tint: 'lilac', path: '/body', status: 'ready' },
    { key: 'machines', title: 'Machine guide', description: 'Photo a machine, learn to use it', icon: 'machine', tint: 'mint', path: '/machines', status: 'ready' },
    { key: 'supplements', title: 'Supplement guide', description: 'AI picks and global stores', icon: 'supplements', tint: 'lilac', path: '/supplements', status: 'ready' },
    { key: 'workouts', title: 'Workouts', description: 'Routines, sets and progress', icon: 'workouts', tint: 'peach', path: '/workouts', status: 'ready' },
    { key: 'requests', title: 'Requests', description: 'Approve or reject orders', icon: 'requests', tint: 'mint', path: '/admin', status: 'ready', adminOnly: true },
    { key: 'customers', title: 'Customers', description: 'Credits, suspend, reactivate', icon: 'customers', tint: 'lilac', path: '/admin/customers', status: 'ready', adminOnly: true },
    { key: 'settings', title: 'Settings', description: 'Claude API key and credits', icon: 'settings', tint: 'peach', path: '/admin/settings', status: 'ready', adminOnly: true },
];
