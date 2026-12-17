import { jest } from '@jest/globals';
import bootstrapAdmin from '@flarum/jest-config/src/bootstrap/admin';
import app from 'flarum/admin/app';
import DoFollowListModal from '../../../src/admin/components/Modals/DoFollowListModal';

beforeAll(() => {
  bootstrapAdmin();
  app.boot();
});

afterEach(() => jest.restoreAllMocks());

it.each([
  ['https://forum.example.com', 'forum.example.com'],
  ['https://community.example.co.uk:8443/forum', 'community.example.co.uk'],
  ['http://192.0.2.1:8080', '192.0.2.1'],
])('uses the full forum hostname from %s for the default entry', (baseUrl, hostname) => {
  jest.spyOn(app.forum, 'attribute').mockReturnValue(baseUrl);

  expect(DoFollowListModal.prototype.getDomainFromBase()).toBe(hostname);
});
