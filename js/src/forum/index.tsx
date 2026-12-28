import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import LinkButton from 'flarum/common/components/LinkButton';
export { default as extend } from './extend';

app.initializers.add('huseyinfiliz/awards', () => {
  extend(IndexSidebar.prototype, 'navItems', function (items) {
    if (app.forum.attribute('canViewAwards') !== false) {
      const navTitle = app.forum.attribute<string>('awardsNavTitle') || 'Awards';
      const navIcon = app.forum.attribute('awardsNavIcon') || 'fas fa-trophy';
      items.add(
        'awards',
        LinkButton.component(
          {
            href: app.route('awards'),
            icon: navIcon,
          },
          navTitle
        ),
        85
      );
    }
  });
});
