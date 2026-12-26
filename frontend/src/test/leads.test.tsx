import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom';
import * as useAuthModule from '@/hooks/useAuth';
import { leadsService } from '@/services/leads.service';
import LeadsPage from '@/pages/leads/LeadsAdvancedPage';
import LeadFormPage from '@/pages/leads/LeadFormPage';
import LeadDetailsPage from '@/pages/leads/LeadDetailsActionsPage';
import LeadImportPage from '@/pages/leads/LeadImportMappingPage';
import LeadConfigurationPage from '@/pages/leads/LeadConfigurationAdvancedPage';
import LeadDashboardPage from '@/pages/leads/LeadDashboardPage';
import { LeadSummaryCard } from '@/components/leads/LeadSummaryCard';
import { dateRange, whatsappLink } from '@/utils/leads';

vi.mock('@/services/leads.service', async (original) => {
  const { leadsService: real } = await original<typeof import('@/services/leads.service')>();
  return { leadsService: Object.fromEntries(Object.keys(real).map((key) => [key, vi.fn()])) };
});
const service = vi.mocked(leadsService);
const lead = {
  id: 7, lead_number: 'LD-2026-000007', display_name: 'Asha Example', company_name: 'Example Co', email: 'asha@example.test', phone: '+919800000001', priority: 'medium' as const,
  interest_level: 'warm' as const, lead_source_id: 1, lead_status_id: 10, status: { id: 10, name: 'New', lifecycle_category: 'new' as const }, source: { id: 1, name: 'Website' }, assignee: null,
  created_at: '2026-12-20T10:00:00Z', updated_at: '2026-12-20T10:00:00Z', interests: [], requirement_summary: 'A website',
};
const item = (id: number, name: string, extra = {}) => ({ id, name, slug: name.toLowerCase(), is_active: true, sort_order: 0, ...extra });
const page = (data: unknown[], total = data.length) => ({ success: true, message: '', data, meta: { current_page: 1, last_page: Math.max(1, Math.ceil(total / 20)), per_page: 20, total } }) as never;

let permissions: string[] | 'all';
beforeEach(() => {
  vi.clearAllMocks();
  localStorage.clear();
  permissions = 'all';
  vi.spyOn(useAuthModule, 'useAuth').mockImplementation(() => ({
    timezone: 'Asia/Kolkata', paginationSize: 20, settings: null, hasPermission: (name: string) => permissions === 'all' || permissions.includes(name),
  }) as unknown as ReturnType<typeof useAuthModule.useAuth>);
  service.list.mockResolvedValue(page([lead], 45));
  service.get.mockResolvedValue(lead as never);
  service.sources.mockResolvedValue([item(1, 'Website'), item(2, 'Old source', { is_active: false })]);
  service.statuses.mockResolvedValue([item(10, 'New', { lifecycle_category: 'new' }), item(11, 'Qualified', { lifecycle_category: 'qualified' }), item(12, 'Not suitable', { lifecycle_category: 'disqualified' })]);
  service.interests.mockResolvedValue([item(20, 'SEO')]);
  service.configuration.mockResolvedValue([item(30, 'No budget')]);
  service.assignableUsers.mockResolvedValue([{ id: 5, name: 'Ravi Sales' }]);
  service.notes.mockResolvedValue([]);
  service.history.mockResolvedValue({ status_history: [], assignments: [], contact_outcomes: [], audit: [] });
  service.importHistory.mockResolvedValue(page([]));
  service.dashboard.mockResolvedValue({ metrics: {} } as never);
});

function Where() {
  const { pathname, search } = useLocation();
  return <output data-testid="where">{pathname + search}</output>;
}
function open(path: string) {
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter initialEntries={[path]}>
        <Where />
        <Routes>
          <Route path="/leads" element={<LeadsPage />} />
          <Route path="/leads/archived" element={<LeadsPage view="archived" />} />
          <Route path="/leads/new" element={<LeadFormPage />} />
          <Route path="/leads/import" element={<LeadImportPage />} />
          <Route path="/leads/dashboard" element={<LeadDashboardPage />} />
          <Route path="/leads/configuration" element={<LeadConfigurationPage />} />
          <Route path="/leads/:id/edit" element={<LeadFormPage />} />
          <Route path="/leads/:id" element={<LeadDetailsPage />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
  return userEvent.setup();
}
const conflict = (data: object) => Object.assign(new Error('conflict'), { isAxiosError: true, response: { status: 409, data: { success: false, message: 'Possible duplicate', data } } });

describe('Lead list', () => {
  it('sends one search after typing pauses and keeps it in the address', async () => {
    const user = open('/leads?page=2');
    await screen.findByText('Asha Example');
    const before = service.list.mock.calls.length;
    await user.type(screen.getByLabelText('Search leads'), 'Asha');
    await waitFor(() => expect(service.list).toHaveBeenLastCalledWith(expect.objectContaining({ search: 'Asha', page: 1 })));
    expect(service.list.mock.calls.length).toBe(before + 1);
    expect(screen.getByTestId('where')).toHaveTextContent('/leads?search=Asha');
  });

  it('applies the filters from the address, including the contacted dates, and clears them', async () => {
    const user = open('/leads?contacted_from=2026-12-01&priority=high');
    await waitFor(() => expect(service.list).toHaveBeenCalledWith(expect.objectContaining({ contacted_from: '2026-12-01', priority: 'high' })));
    expect(screen.getByLabelText('Last contacted from')).toHaveValue('2026-12-01');
    await user.click(screen.getByRole('button', { name: 'Clear filters' }));
    await waitFor(() => expect(screen.getByTestId('where')).toHaveTextContent(/^\/leads$/));
  });

  it('changes page and remembers hidden columns', async () => {
    const user = open('/leads');
    await screen.findByText('Asha Example');
    await user.click(screen.getByRole('button', { name: 'Next page' }));
    await waitFor(() => expect(service.list).toHaveBeenLastCalledWith(expect.objectContaining({ page: 2 })));
    await user.click(screen.getByRole('button', { name: 'Columns' }));
    await user.click(screen.getByRole('checkbox', { name: 'Company' }));
    expect(screen.queryByRole('columnheader', { name: 'Company' })).not.toBeInTheDocument();
    expect(JSON.parse(localStorage.getItem('crm.leads.columns')!)).not.toContain('company');
  });

  it('confirms a bulk change to every matching lead and reports the ones left out', async () => {
    service.bulk.mockResolvedValue({ affected: 44, skipped_count: 0, failed_count: 1, skipped: [], failed: [{ id: 9, lead_number: 'LD-2026-000009', reason: 'Not allowed.' }] });
    const user = open('/leads?priority=low');
    await user.click(await screen.findByLabelText('Select Asha Example'));
    await user.click(screen.getByRole('button', { name: 'Select all 45 matching' }));
    await user.selectOptions(screen.getByLabelText('Bulk priority'), 'high');
    expect(service.bulk).not.toHaveBeenCalled();
    await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Apply' }));
    expect(service.bulk).toHaveBeenCalledWith('priority', { priority: 'high', select_all: true, filters: { priority: 'low' } });
    expect(await screen.findByText('Not allowed.', { exact: false })).toBeInTheDocument();
  });

  it('asks for a reason before a bulk disqualification', async () => {
    service.bulk.mockResolvedValue({ affected: 1, skipped_count: 0, failed_count: 0, skipped: [], failed: [] });
    const user = open('/leads');
    await user.click(await screen.findByLabelText('Select Asha Example'));
    await user.selectOptions(screen.getByLabelText('Bulk status'), 'Not suitable');
    const dialog = await screen.findByRole('dialog');
    expect(within(dialog).getByRole('button', { name: 'Change status' })).toBeDisabled();
    await within(dialog).findByRole('option', { name: 'No budget' });
    await user.selectOptions(within(dialog).getByLabelText(/Disqualification reason/), 'No budget');
    await user.click(within(dialog).getByRole('button', { name: 'Change status' }));
    expect(service.bulk).toHaveBeenCalledWith('status', expect.objectContaining({ lead_ids: [7], lead_status_id: 12, disqualification_reason_id: 30 }));
  });

  it('hides actions the person has no permission for', async () => {
    permissions = ['leads.view'];
    open('/leads');
    await screen.findByText('Asha Example');
    for (const name of ['Create lead', 'Quick add', 'Export CSV']) expect(screen.queryByText(name)).not.toBeInTheDocument();
    expect(screen.queryByLabelText('Select Asha Example')).not.toBeInTheDocument();
    expect(service.assignableUsers).not.toHaveBeenCalled();
  });

  it('shows an error with a retry', async () => {
    service.list.mockRejectedValueOnce(new Error('down'));
    const user = open('/leads/archived');
    await user.click(await screen.findByRole('button', { name: 'Try again' }));
    expect(await screen.findByText('Asha Example')).toBeInTheDocument();
    expect(service.list).toHaveBeenLastCalledWith(expect.objectContaining({ archived: 1 }));
  });
});

describe('Lead form', () => {
  it('needs a name, a way to make contact and a source', async () => {
    const user = open('/leads/new');
    const save = screen.getByRole('button', { name: 'Create lead' });
    await user.type(screen.getByLabelText('Name'), 'New Person');
    await screen.findByRole('option', { name: 'Website' });
    expect(screen.queryByRole('option', { name: /Old source/ })).not.toBeInTheDocument();
    await user.selectOptions(screen.getByLabelText(/Lead source/), 'Website');
    expect(save).toBeDisabled();
    await user.type(screen.getByLabelText('Primary phone'), '+919800000002');
    expect(save).toBeEnabled();
  });

  it('keeps the entered values on a duplicate and saves again with a reason', async () => {
    service.create.mockRejectedValueOnce(conflict({ matches: [{ ...lead, archived: false }], restricted_count: 1, can_override: true })).mockResolvedValueOnce({ ...lead, id: 8 } as never);
    const user = open('/leads/new');
    await user.type(screen.getByLabelText('Name'), 'Asha Again');
    await user.type(screen.getByLabelText('Email'), 'asha@example.test');
    await screen.findByRole('option', { name: 'Website' });
    await user.selectOptions(screen.getByLabelText(/Lead source/), 'Website');
    await user.click(screen.getByRole('button', { name: 'Create lead' }));
    const dialog = await screen.findByRole('dialog', { name: 'Possible duplicate' });
    expect(dialog).toHaveTextContent('1 matching lead belongs to a colleague');
    await user.type(within(dialog).getByLabelText(/Reason for keeping/), 'Different branch');
    await user.click(within(dialog).getByRole('button', { name: 'Save as separate lead' }));
    expect(service.create).toHaveBeenLastCalledWith(expect.objectContaining({ display_name: 'Asha Again', override_duplicate: true, duplicate_override_reason: 'Different branch' }));
    await waitFor(() => expect(screen.getByTestId('where')).toHaveTextContent('/leads/8'));
  });

  it('offers no override without the permission', async () => {
    service.create.mockRejectedValueOnce(conflict({ matches: [], restricted_count: 1, can_override: false }));
    const user = open('/leads/new');
    await user.type(screen.getByLabelText('Name'), 'Asha');
    await user.type(screen.getByLabelText('Email'), 'asha@example.test');
    await screen.findByRole('option', { name: 'Website' });
    await user.selectOptions(screen.getByLabelText(/Lead source/), 'Website');
    await user.click(screen.getByRole('button', { name: 'Create lead' }));
    expect(await screen.findByRole('dialog')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Save as separate lead' })).not.toBeInTheDocument();
  });

  it('edits without sending fields that have their own permission', async () => {
    service.update.mockResolvedValue(lead as never);
    const user = open('/leads/7/edit');
    const city = await screen.findByLabelText('City');
    await user.type(city, 'Kochi');
    await user.click(screen.getByRole('button', { name: 'Save changes' }));
    const [id, payload] = service.update.mock.calls[0];
    expect(id).toBe(7);
    expect(payload).toMatchObject({ city: 'Kochi', display_name: 'Asha Example' });
    for (const key of ['priority', 'assigned_to', 'lead_status_id']) expect(payload).not.toHaveProperty(key);
  });

  it('shows the server message beside the field', async () => {
    service.create.mockRejectedValueOnce(Object.assign(new Error(), { isAxiosError: true, response: { status: 422, data: { message: 'x', errors: { phone: ['Enter a valid phone number.'] } } } }));
    const user = open('/leads/new');
    await user.type(screen.getByLabelText('Name'), 'Asha');
    await user.type(screen.getByLabelText('Primary phone'), '12');
    await screen.findByRole('option', { name: 'Website' });
    await user.selectOptions(screen.getByLabelText(/Lead source/), 'Website');
    await user.click(screen.getByRole('button', { name: 'Create lead' }));
    expect(await screen.findByText('Enter a valid phone number.')).toBeInTheDocument();
    expect(screen.getByLabelText('Primary phone')).toHaveAttribute('aria-invalid', 'true');
  });
});

describe('Lead details', () => {
  it('unassigns, and clears a qualification score', async () => {
    service.get.mockResolvedValue({ ...lead, assignee: { id: 5, name: 'Ravi Sales' }, qualification_score: 40 } as never);
    service.assign.mockResolvedValue(lead as never);
    service.qualification.mockResolvedValue(lead as never);
    const user = open('/leads/7');
    await user.selectOptions(await screen.findByLabelText('Assigned to'), '');
    expect(service.assign).toHaveBeenCalledWith(7, null);
    const score = screen.getByLabelText('Score (0–100)');
    await user.clear(score);
    expect(score).toHaveValue(null);
    await user.click(screen.getByRole('button', { name: 'Save qualification' }));
    expect(service.qualification).toHaveBeenCalledWith(7, expect.objectContaining({ qualification_score: null, requirement_summary: 'A website' }));
  });

  it('keeps typed qualification values when another action refreshes the lead', async () => {
    service.priority.mockImplementation(async () => { service.get.mockResolvedValue({ ...lead, priority: 'high', updated_at: '2026-12-26T00:00:00Z' } as never); return lead as never; });
    const user = open('/leads/7');
    await user.type(await screen.findByLabelText('Score (0–100)'), '85');
    await user.selectOptions(screen.getByLabelText('Priority'), 'high');
    await waitFor(() => expect(screen.getByLabelText('Priority')).toHaveValue('high'));
    expect(screen.getByLabelText('Score (0–100)')).toHaveValue(85);
  });

  it('asks for a reason to reopen a disqualified lead', async () => {
    service.get.mockResolvedValue({ ...lead, lead_status_id: 12, status: { id: 12, name: 'Not suitable', lifecycle_category: 'disqualified' } } as never);
    const user = open('/leads/7');
    await screen.findByRole('option', { name: 'Qualified' });
    await user.selectOptions(screen.getByLabelText('Status'), 'Qualified');
    await user.type(within(screen.getByRole('dialog')).getByLabelText(/Reason/), 'Budget approved');
    await user.click(screen.getByRole('button', { name: 'Change status' }));
    expect(service.status).toHaveBeenCalledWith(7, 11, { reason: 'Budget approved' });
  });

  it('offers only restore on an archived lead', async () => {
    service.get.mockResolvedValue({ ...lead, archived_at: '2026-12-21T00:00:00Z' } as never);
    service.restore.mockResolvedValue(lead as never);
    const user = open('/leads/7');
    await user.click(await screen.findByRole('button', { name: 'Restore lead' }));
    expect(service.restore).toHaveBeenCalledWith(7);
    expect(screen.queryByRole('link', { name: 'Edit' })).not.toBeInTheDocument();
    expect(screen.queryByLabelText('New note')).not.toBeInTheDocument();
  });

  it('edits only the notes the server allows, and shows markup as text', async () => {
    const note = { id: 1, content: '<img src=x onerror=alert(1)>', created_at: lead.created_at, updated_at: lead.created_at, edited: false, can_edit: true, user: { id: 5, name: 'Ravi Sales' } };
    service.notes.mockResolvedValue([note, { ...note, id: 2, content: 'Someone else', can_edit: false }]);
    service.updateNote.mockResolvedValue(note);
    const user = open('/leads/7');
    expect(await screen.findByText(note.content)).toBeInTheDocument();
    expect(screen.getAllByRole('button', { name: 'Edit note' })).toHaveLength(1);
    await user.click(screen.getByRole('button', { name: 'Edit note' }));
    const box = screen.getByRole('textbox', { name: 'Edit note' });
    await user.clear(box);
    await user.type(box, 'Corrected');
    await user.click(screen.getByRole('button', { name: 'Save note' }));
    expect(service.updateNote).toHaveBeenCalledWith(7, 1, 'Corrected');
  });
});

describe('Import, configuration and dashboard', () => {
  const preview = { batch_id: 3, headers: ['Name', 'Mail'], mapping: { Name: 'display_name', Mail: 'email' }, fields: ['display_name', 'email', 'city'], sample: [{ row: 2, display_name: 'A' }], total_rows: 2, valid_rows: 1, invalid_rows: 1, possible_duplicates: 0, errors: [{ row: 3, error: 'A name is needed.' }] };

  it('must check the file again after the columns change', async () => {
    service.importPreview.mockResolvedValue(preview);
    service.importValidate.mockResolvedValue({ ...preview, mapping: { Name: 'display_name', Mail: 'city' } });
    service.importConfirm.mockResolvedValue({ batch_id: 3, imported: 1, updated: 0, skipped: 0, failed: 1 });
    const user = open('/leads/import');
    await user.upload(screen.getByLabelText('Spreadsheet file'), new File(['Name'], 'leads.csv', { type: 'text/csv' }));
    await user.click(screen.getByRole('button', { name: 'Preview file' }));
    expect(await screen.findByText('Row 3: A name is needed.')).toBeInTheDocument();
    await user.selectOptions(screen.getByLabelText('Map Mail'), 'city');
    expect(screen.getByRole('button', { name: 'Import 1 row' })).toBeDisabled();
    await user.click(screen.getByRole('button', { name: 'Check again' }));
    await waitFor(() => expect(screen.getByRole('button', { name: 'Import 1 row' })).toBeEnabled());
    await user.click(screen.getByRole('button', { name: 'Import 1 row' }));
    expect(service.importConfirm).toHaveBeenCalledWith(3, 'skip', { Name: 'display_name', Mail: 'city' });
    expect(await screen.findByText(/1 added, 0 updated, 0 skipped, 1 failed/)).toBeInTheDocument();
  });

  it('protects built-in statuses and sends the stage only for statuses', async () => {
    service.configuration.mockImplementation(async (type) => (type === 'statuses' ? [item(10, 'New', { is_default: true, is_system: true, lifecycle_category: 'new' })] : [item(1, 'Website')]));
    service.createConfiguration.mockResolvedValue(item(9, 'Expo'));
    const user = open('/leads/configuration');
    await user.type(await screen.findByLabelText(/^Name/), 'Expo');
    await user.click(screen.getByRole('button', { name: 'Add source' }));
    expect(service.createConfiguration).toHaveBeenCalledWith('sources', expect.not.objectContaining({ lifecycle_category: expect.anything() }));
    await user.click(screen.getByRole('button', { name: 'Statuses' }));
    await screen.findByRole('button', { name: 'Edit New' });
    expect(screen.queryByRole('button', { name: 'Deactivate New' })).not.toBeInTheDocument();
  });

  it('shows dashboard figures for the chosen period', async () => {
    service.dashboard.mockResolvedValue({
      metrics: { total_active: 4, new: 1, assigned: 2, unassigned: 2, contacted: 1, qualified: 1, on_hold: 0, disqualified: 1, qualification_rate: 25 },
      by_status: [{ name: 'New', total: 1 }], by_source: [], by_priority: [], by_interest: [], trend: [{ date: '2026-12-20', total: 3 }, { date: '2026-12-22', total: 1 }], recent_leads: [], staff_performance: [],
    });
    const user = open('/leads/dashboard');
    expect(await screen.findByText('25%')).toBeInTheDocument();
    await user.selectOptions(screen.getByLabelText('Period'), 'All time');
    await waitFor(() => expect(service.dashboard).toHaveBeenLastCalledWith({}));
  });
});

describe('Main dashboard lead summary', () => {
  it('shows the figures, the newest leads and quick add only when permitted', async () => {
    permissions = ['leads.view'];
    render(<QueryClientProvider client={new QueryClient()}><MemoryRouter><LeadSummaryCard metrics={{ total_active: 12, new: 3, unassigned: 4, qualified: 5 }} /></MemoryRouter></QueryClientProvider>);
    expect(await screen.findByRole('link', { name: 'Asha Example' })).toBeInTheDocument();
    expect(screen.getByText('12')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Quick add lead' })).not.toBeInTheDocument();
  });
});

describe('Lead helpers', () => {
  it('works out dates in the organization time zone', () => {
    const lateEvening = new Date('2026-12-31T20:00:00Z'); // already 1 January in India
    expect(dateRange('today', 'Asia/Kolkata', lateEvening)).toEqual({ from: '2027-01-01', to: '2027-01-01' });
    expect(dateRange('last_month', 'Asia/Kolkata', lateEvening)).toEqual({ from: '2026-12-01', to: '2026-12-31' });
    expect(dateRange('last_7_days', 'UTC', lateEvening)).toEqual({ from: '2026-12-25', to: '2026-12-31' });
  });

  it('links WhatsApp only for full international numbers', () => {
    expect(whatsappLink('+91 98000-00001')).toBe('https://wa.me/919800000001');
    expect(whatsappLink('09800000001')).toBeNull();
    expect(whatsappLink(null)).toBeNull();
  });
});
