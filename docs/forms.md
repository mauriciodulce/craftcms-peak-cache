# Forms and parts for each visitor

## Peak Forms

It works without changes. Its form has no token, so the page is saved with the blank form. What a visitor sends, the check of each field and the results go to PHP and are never saved. A change in a form refreshes its pages.

## Other forms

`@csrf` starts a session, so a page with it is never saved. Use this in its place:

```blade
<form method="post" action="/subscribe">
    <x-craftcms-peak-cache::csrf />
    …
</form>
```

The page is saved with an empty field. When a visitor focuses the form, a small script asks for their token. If the form stays open for more than 30 minutes, it asks for another one. It needs JavaScript.

From then on that visitor has a session, so PHP answers their pages until it ends.

## Parts for each visitor

```blade
<x-craftcms-peak-cache::dynamic view="partials.greeting" :data="['section' => 'news']" class="mt-8">
    Loading…
</x-craftcms-peak-cache::dynamic>
```

The page is saved with what is inside the component, and each visit asks for the view apart. The view and its data travel encrypted in the page, so nobody can ask for another view, but anybody can ask for the same one again: check permissions inside the view. The data has to fit in JSON: pass an ID, not an entry.

When the part arrives, the element sends `peak-cache:included`; if it fails, it keeps its content and sends `peak-cache:failed`. Scripts inside the part do not run.
