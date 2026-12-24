import { render, screen } from '@testing-library/react';
import { expect, test } from 'vitest';
import { Button } from '@/components/ui/button';

test('slotted dashboard navigation renders a single link without crashing', () => {
  render(<Button asChild><a href="/users">Manage users</a></Button>);
  expect(screen.getByRole('link', { name: 'Manage users' })).toHaveAttribute('href', '/users');
});
