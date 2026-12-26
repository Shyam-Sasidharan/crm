import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { toast } from 'sonner';
import { useAuth } from '@/hooks/useAuth';
import { leadsService, type DuplicatePolicy, type ImportPreview, type ImportResult } from '@/services/leads.service';
import { PageHeader } from '@/components/common/PageHeader';
import { Pagination } from '@/components/common/Pagination';
import { FormField } from '@/components/forms/FormField';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Select } from '@/components/ui/select';
import { getApiErrorMessage } from '@/utils/errors';
import { formatDateTime } from '@/utils/format';
import { saveBlob, titleCase } from '@/utils/leads';

export default function LeadImportMappingPage() {
  const { hasPermission, timezone } = useAuth();
  const client = useQueryClient();
  const [file, setFile] = useState<File | null>(null);
  const [preview, setPreview] = useState<ImportPreview | null>(null);
  const [mapping, setMapping] = useState<Record<string, string>>({});
  const [policy, setPolicy] = useState<DuplicatePolicy>('skip');
  const [result, setResult] = useState<ImportResult | null>(null);
  const [page, setPage] = useState(1);
  const history = useQuery({ queryKey: ['lead-imports', page], queryFn: () => leadsService.importHistory(page) });
  const onError = (error: unknown) => { toast.error(getApiErrorMessage(error)); };
  const show = (next: ImportPreview) => { setPreview(next); setMapping(next.mapping); };
  const upload = useMutation({ mutationFn: (chosen: File) => leadsService.importPreview(chosen), onSuccess: (next) => { show(next); setResult(null); }, onError });
  const validate = useMutation({ mutationFn: () => leadsService.importValidate(preview!.batch_id, mapping), onSuccess: (next) => { show(next); toast.success('Checked again with the new columns.'); }, onError });
  const confirm = useMutation({
    mutationFn: () => leadsService.importConfirm(preview!.batch_id, policy, mapping),
    onSuccess: (outcome) => {
      setResult(outcome);
      setPreview(null);
      setFile(null);
      ['lead-imports', 'leads', 'leads-dashboard', 'dashboard', 'lead-config'].forEach((key) => client.invalidateQueries({ queryKey: [key] }));
      toast.success('Import finished.');
    },
    onError,
  });
  const download = useMutation({ mutationFn: async ({ get, name }: { get: () => Promise<Blob>; name: string }) => saveBlob(await get(), name), onError: () => { toast.error('The file could not be downloaded.'); } });
  const changed = preview !== null && preview.headers.some((header) => (mapping[header] ?? '') !== (preview.mapping[header] ?? ''));
  const used = Object.values(mapping).filter((field) => field && field !== 'custom_requirement');
  const repeated = used.find((field, index) => used.indexOf(field) !== index);
  const columns = preview ? [...new Set(preview.sample.flatMap((row) => Object.keys(row)))] : [];

  return (
    <div className="space-y-5">
      <PageHeader title="Import leads" description="Upload a CSV or XLSX file, check it, then confirm. Nothing is saved before you confirm." actions={(['csv', 'xlsx'] as const).map((format) => (
        <Button key={format} size="sm" variant="outline" onClick={() => download.mutate({ get: () => leadsService.importTemplate(format), name: `lead-import-template.${format}` })}>{format.toUpperCase()} template</Button>
      ))} />
      <Card>
        <CardHeader><CardTitle>Upload spreadsheet</CardTitle><CardDescription>Up to 10,000 rows and 10 MB. Files exported from Meta Lead Ads are recognised.</CardDescription></CardHeader>
        <CardContent className="space-y-4">
          <div>
            <label className="mb-1.5 block text-sm font-medium" htmlFor="lead-import-file">Spreadsheet file</label>
            <input key={result?.batch_id ?? 'new'} id="lead-import-file" type="file" accept=".csv,.txt,.xlsx" className="block w-full text-sm" onChange={(event) => { setFile(event.target.files?.[0] ?? null); setPreview(null); setResult(null); }} />
          </div>
          <Button disabled={!file} isLoading={upload.isPending} onClick={() => file && upload.mutate(file)}>Preview file</Button>
          {result && (
            <p role="status" className="rounded-md border border-border bg-surface-muted p-3 text-sm">
              Import finished: {result.imported} added, {result.updated} updated, {result.skipped} skipped, {result.failed} failed.
              {result.failed + result.skipped > 0 && <Button size="sm" variant="ghost" onClick={() => download.mutate({ get: () => leadsService.importErrors(result.batch_id), name: `import-${result.batch_id}-errors.csv` })}>Download the rows left out</Button>}
            </p>
          )}
        </CardContent>
      </Card>
      {preview && (
        <Card>
          <CardHeader><CardTitle>Check the file</CardTitle><CardDescription>{preview.total_rows} rows · {preview.valid_rows} valid · {preview.invalid_rows} invalid · {preview.possible_duplicates} possible duplicates</CardDescription></CardHeader>
          <CardContent className="space-y-5 text-sm">
            <fieldset>
              <legend className="mb-2 font-medium">Column mapping</legend>
              <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {preview.headers.map((header) => (
                  <label key={header} className="space-y-1">
                    <span className="block break-words text-xs text-muted-foreground">{header}</span>
                    <Select aria-label={`Map ${header}`} value={mapping[header] ?? ''} onChange={(event) => setMapping((current) => ({ ...current, [header]: event.target.value }))}>
                      <option value="">Ignore column</option>
                      {preview.fields.map((field) => <option key={field} value={field}>{titleCase(field)}</option>)}
                    </Select>
                  </label>
                ))}
              </div>
              {repeated && <p role="alert" className="mt-2 font-medium text-danger">{titleCase(repeated)} is chosen for more than one column.</p>}
              {changed && !repeated && <Button className="mt-3" size="sm" variant="outline" isLoading={validate.isPending} onClick={() => validate.mutate()}>Check again</Button>}
            </fieldset>
            {preview.sample.length > 0 && (
              <div>
                <h3 className="mb-2 font-medium">First valid rows</h3>
                <div className="overflow-x-auto rounded-md border border-border" tabIndex={0} role="region" aria-label="Sample rows">
                  <table className="w-full text-xs">
                    <thead><tr className="border-b border-border text-left">{columns.map((column) => <th key={column} scope="col" className="whitespace-nowrap p-2 font-medium">{titleCase(column)}</th>)}</tr></thead>
                    <tbody>{preview.sample.map((row, index) => <tr key={index} className="border-b border-border last:border-0">{columns.map((column) => <td key={column} className="max-w-60 truncate p-2">{String(row[column] ?? '')}</td>)}</tr>)}</tbody>
                  </table>
                </div>
              </div>
            )}
            {preview.errors.length > 0 && (
              <div>
                <h3 className="mb-2 font-medium">Rows that will not be imported</h3>
                <ul className="max-h-48 list-inside list-disc overflow-y-auto" tabIndex={0} aria-label="Rows with errors">{preview.errors.map((item, index) => <li key={index}>Row {item.row}: {item.error}</li>)}</ul>
              </div>
            )}
            <div className="flex flex-wrap items-end gap-3">
              <div className="w-72 max-w-full"><FormField label="When a lead already exists">
                <Select value={policy} onChange={(event) => setPolicy(event.target.value as DuplicatePolicy)}>
                  <option value="skip">Skip the row</option>
                  <option value="update">Update the existing lead</option>
                  {hasPermission('leads.override_duplicates') && <option value="create">Add a separate lead</option>}
                </Select>
              </FormField></div>
              <Button disabled={changed || Boolean(repeated) || !preview.valid_rows} isLoading={confirm.isPending} onClick={() => confirm.mutate()}>Import {preview.valid_rows} {preview.valid_rows === 1 ? 'row' : 'rows'}</Button>
              <Button variant="outline" onClick={() => setPreview(null)}>Cancel</Button>
            </div>
            {changed && !repeated && <p className="text-muted-foreground">Check the file again before importing, because the columns changed.</p>}
          </CardContent>
        </Card>
      )}
      <Card>
        <CardHeader><CardTitle>Import history</CardTitle></CardHeader>
        <CardContent className="overflow-x-auto" tabIndex={0} role="region" aria-label="Import history">
          {history.isError && <p role="alert" className="text-sm text-danger">The history could not be loaded.</p>}
          {history.data?.data.length === 0 && <p className="text-sm text-muted-foreground">No files imported yet.</p>}
          {Boolean(history.data?.data.length) && (
            <table className="w-full text-sm">
              <thead><tr className="border-b border-border text-left text-muted-foreground">{['File', 'Date', 'Status', 'Added', 'Updated', 'Duplicates', 'Failed', 'Rows left out'].map((name) => <th key={name} scope="col" className="p-2 font-medium">{name}</th>)}</tr></thead>
              <tbody>{history.data?.data.map((batch) => (
                <tr key={batch.id} className="border-b border-border last:border-0">
                  <td className="p-2">{batch.original_filename}<div className="text-xs text-muted-foreground">{batch.importer?.name}</div></td>
                  <td className="whitespace-nowrap p-2">{formatDateTime(batch.created_at, timezone)}</td>
                  <td className="p-2"><Badge variant="neutral">{titleCase(batch.status)}</Badge></td>
                  <td className="p-2">{batch.imported_rows}</td><td className="p-2">{batch.updated_rows}</td><td className="p-2">{batch.duplicate_rows}</td><td className="p-2">{batch.failed_rows}</td>
                  <td className="p-2">{batch.failed_rows + batch.duplicate_rows > 0 ? <Button size="sm" variant="ghost" aria-label={`Download rows left out of ${batch.original_filename}`} onClick={() => download.mutate({ get: () => leadsService.importErrors(batch.id), name: `import-${batch.id}-errors.csv` })}>Download</Button> : '—'}</td>
                </tr>
              ))}</tbody>
            </table>
          )}
          {history.data && history.data.meta.last_page > 1 && <Pagination meta={history.data.meta} onPageChange={setPage} />}
        </CardContent>
      </Card>
    </div>
  );
}
