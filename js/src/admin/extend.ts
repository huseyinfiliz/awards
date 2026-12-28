import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';
import commonExtenders from '../common/extend';
import AwardsPage from './components/AwardsPage';

export default [
  ...commonExtenders,

  new Extend.Admin()
    .page(AwardsPage)
    .permission(
      () => ({
        icon: 'fas fa-cog',
        label: app.translator.trans('huseyinfiliz-awards.admin.permissions.manage'),
        permission: 'awards.manage',
      }),
      'moderate'
    )
    .permission(
      () => ({
        icon: 'fas fa-vote-yea',
        label: app.translator.trans('huseyinfiliz-awards.admin.permissions.vote'),
        permission: 'awards.vote',
      }),
      'reply'
    )
    .permission(
      () => ({
        icon: 'fas fa-trophy',
        label: app.translator.trans('huseyinfiliz-awards.admin.permissions.view'),
        permission: 'awards.view',
        allowGuest: true,
      }),
      'view'
    )
    .permission(
      () => ({
        icon: 'fas fa-chart-bar',
        label: app.translator.trans('huseyinfiliz-awards.admin.permissions.view_results'),
        permission: 'awards.viewResults',
      }),
      'moderate'
    ),
];
