import app from 'flarum/admin/app';
import extendDashboardPage from './extenders/extendDashboardPage';
import extendFormGroup from './extenders/extendFormGroup';
import extendPermissionGrid from './extenders/extendPermissionGrid';
import extendSitemapSettingsPage from './extenders/extendSitemapSettingsPage';

export { default as extend } from './extend';

app.initializers.add('fof-seo', () => {
  extendDashboardPage();
  extendFormGroup();
  extendPermissionGrid();
  extendSitemapSettingsPage();
});
