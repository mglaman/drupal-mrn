import { test, expect } from '@playwright/test'

const project = {
  branches: [{ name: '1.0.x' }],
  tags: [{ name: '1.0.1' }, { name: '1.0.0' }],
}
const notes = '<h3>Contributors (1)</h3><p>Changes since 1.0.0</p>'

let pageErrors

test.beforeEach(async ({ page }) => {
  pageErrors = []
  page.on('pageerror', (error) => pageErrors.push(error.message))

  // The last matching route wins: block every outside service, then answer for
  // the API.
  await page.route((url) => url.hostname !== 'localhost', (route) => route.abort())
  await page.route('https://api.drupal-mrn.dev/**', (route) => {
    const url = new URL(route.request().url())
    const headers = { 'Access-Control-Allow-Origin': '*' }
    if (url.pathname === '/project') {
      return route.fulfill({ json: project, headers })
    }
    const expected = 'project=token&to=1.0.1&from=1.0.0&format=html'
    if (url.pathname === '/changelog' && url.searchParams.toString() === expected) {
      return route.fulfill({ body: notes, contentType: 'text/html', headers })
    }
    return route.fulfill({ status: 400, json: { message: `Unexpected request: ${url}` }, headers })
  })
})

test.afterEach(() => {
  expect(pageErrors).toEqual([])
})

test('loads the page with its styles', async ({ page }) => {
  await page.goto('/')

  await expect(page.getByRole('heading', { name: 'Generate release notes' })).toBeVisible()
  // A Tailwind utility and a theme color: both disappear if the CSS build breaks.
  await expect(page.getByRole('main')).toHaveCSS('background-color', 'rgb(255, 255, 255)')
  await expect(page.getByRole('button', { name: 'HTML' })).not.toHaveCSS('background-color', 'rgba(0, 0, 0, 0)')
})

test('generates release notes', async ({ page }) => {
  await page.goto('/')
  await page.getByLabel('Project').fill('token')
  await page.getByLabel('Project').blur()
  await page.getByLabel('Version').fill('1.0.1')
  await page.getByLabel('Version').blur()
  await expect(page.getByLabel('Previous release')).toHaveValue('1.0.0')
  await page.getByRole('button', { name: 'Generate release notes' }).click()

  const preview = page.getByRole('region', { name: 'Release notes preview' })
  await expect(preview.getByRole('heading', { name: 'Contributors (1)' })).toBeVisible()
  await expect(preview).toContainText('Changes since 1.0.0')
})
