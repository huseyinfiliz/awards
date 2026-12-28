import Extend from 'flarum/common/extenders';
import commonExtend from '../common/extend';
import ResultsPublishedNotification from './components/ResultsPublishedNotification';

export default [
  ...commonExtend,

  new Extend.Routes()
    .add('awards', '/awards', () => import('./components/AwardsPage'))
    .add('awards.show', '/awards/:id', () => import('./components/AwardsPage'))
    .add('awards.category', '/awards/:id/:category', () => import('./components/AwardsPage')),

  new Extend.Notification().add('awardsResultsPublished', ResultsPublishedNotification),
];
