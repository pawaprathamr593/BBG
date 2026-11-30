import { consumerWorkspace } from './workspace.config';

describe('Consumer workspace profile section', () => {
  it('does not trigger lazy customer identity creation merely by opening Profile', () => {
    const profile = consumerWorkspace.sections.find((section) => section.id === 'profile');

    expect(profile?.actions[0]?.actionType).toBe('getMyCustomerProfile');
    expect(profile?.actions[0]?.autoRunOnSection).toBe(false);
  });
});
