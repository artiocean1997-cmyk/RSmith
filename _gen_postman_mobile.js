/**
 * Generate Postman collection from Flutter API endpoint list.
 * Run: node _gen_postman_mobile.js
 */
const fs = require('fs');
const path = require('path');

const AUTH = [
  { key: 'Authorization', value: 'Bearer {{token}}', type: 'text' },
  { key: 'Accept', value: 'application/json', type: 'text' },
  { key: 'Content-Type', value: 'application/json', type: 'text' },
];
const PUBLIC = [
  { key: 'Accept', value: 'application/json', type: 'text' },
  { key: 'Content-Type', value: 'application/json', type: 'text' },
];

function urlParts(p) {
  const parts = String(p).replace(/^\/+/, '').split('/').filter(Boolean);
  return {
    raw: `{{base_url}}api/${parts.join('/')}`,
    host: ['{{base_url}}api'],
    path: parts,
  };
}

function bodyRaw(obj) {
  return {
    mode: 'raw',
    raw: JSON.stringify(obj, null, 2),
    options: { raw: { language: 'json' } },
  };
}

function req(name, method, apiPath, { auth = true, body, query, description } = {}) {
  const u = urlParts(apiPath);
  if (query && query.length) {
    u.query = query;
    const qs = query
      .filter((q) => !q.disabled)
      .map((q) => `${encodeURIComponent(q.key)}=${encodeURIComponent(q.value)}`)
      .join('&');
    if (qs) u.raw += (u.raw.includes('?') ? '&' : '?') + qs;
  }
  const r = {
    name,
    request: {
      method: method.toUpperCase(),
      header: auth ? AUTH : PUBLIC,
      url: u,
      description: description || `${method.toUpperCase()} {{base_url}}api/${apiPath}`,
    },
    response: [],
  };
  if (body !== undefined) {
    r.request.body = bodyRaw(body);
  }
  return r;
}

/** Helper: list-style POST with common pagination */
function listReq(name, apiPath, extra = {}) {
  return req(name, 'POST', apiPath, {
    body: {
      page: 1,
      limit: 20,
      search: '',
      ...extra,
    },
    description: `List — page/limit/search + module filters.\nAuth: Bearer {{token}}`,
  });
}

function deleteReq(name, apiPath) {
  return req(name, 'POST', apiPath, {
    body: { id: 1 },
    description: 'Soft-delete by id. Auth: Bearer {{token}}',
  });
}

const folders = [];

// ── Auth / Profile ──────────────────────────────────────────
folders.push({
  name: '01 Auth & Profile',
  item: [
    req('Login', 'POST', 'login', {
      auth: false,
      body: {
        username: 'ADMIN',
        password: 'your_password',
        device_details: 'android-app',
        device_token: 'fcm_token_here',
      },
      description:
        'POST login — saves token.\nRequired: username, password\nOptional: device_details, device_token',
    }),
    req('Verify App Key', 'POST', 'verify-appkey', {
      auth: false,
      body: { app_key: '{{app_key}}' },
    }),
    req('Check App Version', 'POST', 'check-app-version', {
      auth: false,
      body: {
        platform: 'android',
        app_version: '1.0.0',
        package_name: 'com.oceancrm.app',
      },
    }),
    req('Get Profile', 'POST', 'get-profile', { body: {} }),
    req('Update Profile', 'POST', 'update-profile', {
      body: {
        full_name: 'John Doe',
        email: 'john@example.com',
        phone: '9876543210',
        address: 'Rajkot',
        country_id: 1,
        state_id: 1,
        city_id: 1,
        area_id: 0,
      },
    }),
    req('Add Current Location', 'POST', 'add-current-location', {
      body: {
        tracking_latitude: '22.2540347',
        tracking_longitude: '70.7894086',
        platform: 'android',
        tracking_address: 'ALPHA ONE COMPLEX, Samrat Industrial Area, Rajkot, Gujarat, 360004, India',
      },
    }),
    req('Role Permission List', 'POST', 'role-permission/list', { body: {} }),
  ],
});

// ── Attendance / Punch ──────────────────────────────────────
folders.push({
  name: '02 Attendance (Punch)',
  item: [
    req('Active Punch In Records', 'POST', 'active-punch-in-records', { body: {} }),
    req('Punch In / Out', 'POST', 'punch-in-out', {
      body: {
        type: 'in',
        latitude: '22.3039',
        longitude: '70.8022',
        address: 'Office - Rajkot',
        remark: '',
      },
      description: 'type: in | out',
    }),
    req('Punch History', 'POST', 'punch-history', {
      body: {
        page: 1,
        limit: 20,
        from_date: '2026-12-01',
        to_date: '2026-12-31',
      },
    }),
  ],
});

// ── Leave ───────────────────────────────────────────────────
folders.push({
  name: '03 Leave',
  item: [
    listReq('Leave List', 'leave/list', { status: '' }),
    req('Leave Type List', 'POST', 'leave/type/list', { body: {} }),
    req('Leave Add/Edit', 'POST', 'leave/add_edit', {
      body: {
        id: 0,
        leave_type_id: 1,
        from_date: '2026-12-15',
        to_date: '2026-12-16',
        days: 2,
        reason: 'Personal work',
        latitude: '22.2540336',
        longitude: '70.789399',
        tracking_address: '',
      },
      description: 'id=0 for add, id>0 for edit',
    }),
    deleteReq('Leave Delete', 'leave/delete'),
  ],
});

// ── Expense ─────────────────────────────────────────────────
folders.push({
  name: '04 Expense',
  item: [
    listReq('Expense List', 'expense/list', {
      check_permission: true,
      from_date: '',
      to_date: '',
      status: '',
    }),
    req('Expense Category List', 'POST', 'expense/category/list', { body: {} }),
    req('Expense Sub Category List', 'POST', 'expense/sub-category/list', {
      body: { category_id: 1 },
    }),
    {
      name: 'Expense Add/Edit',
      request: {
        method: 'POST',
        header: [
          { key: 'Authorization', value: 'Bearer {{token}}', type: 'text' },
          { key: 'Accept', value: 'application/json', type: 'text' },
        ],
        body: {
          mode: 'formdata',
          formdata: [
            { key: 'expense_category_id', value: '1', type: 'text' },
            { key: 'expense_subcategory_id', value: '1', type: 'text' },
            { key: 'date', value: '2026-12-19', type: 'text' },
            { key: 'req_amount', value: '600', type: 'text' },
            { key: 'remark', value: 'test', type: 'text' },
            { key: 'latitude', value: '23.0225', type: 'text', description: 'Required on add' },
            { key: 'longitude', value: '72.5714', type: 'text', description: 'Required on add' },
            { key: 'tracking_address', value: '', type: 'text', description: 'Optional, stored in user_tracking' },
            { key: 'km_qty', value: '', type: 'text', description: 'Required for kilometer-type subcategory' },
            { key: 'edit_id', value: '', type: 'text', description: 'Empty/0 = add, expense id = edit' },
            { key: 'attachment', type: 'file', src: [], description: 'jpg, jpeg, png, webp, pdf' },
          ],
        },
        url: urlParts('expense/add_edit'),
        description: 'Multipart. edit_id empty = add, edit_id > 0 = edit (only Pending expenses).',
      },
      response: [],
    },
    req('Expense Delete', 'POST', 'expense/delete', {
      body: { login_id: 8, expense_id: 1 },
      description: 'Soft-delete own expense. login_id must match the Bearer token user.',
    }),
    req('Expense Chart', 'POST', 'expense/chart', {
      body: { from_date: '2026-12-01', to_date: '2026-12-31' },
    }),
  ],
});

// ── Location Masters ────────────────────────────────────────
folders.push({
  name: '05 Location',
  item: [
    req('Get Country', 'POST', 'get-country', {
      auth: false,
      body: {},
      description: 'Public. No Authorization header. POST {{base_url}}api/get-country',
    }),
    req('Get State', 'POST', 'get-state', {
      auth: false,
      body: { country_id: 1 },
      description: 'Public. No Authorization header. Requires country_id.',
    }),
    req('Get City', 'POST', 'get-city', {
      auth: false,
      body: { country_id: '1', state_id: '42' },
      description: 'Public. No Authorization header. Body: country_id and state_id.',
    }),
    req('Get Area', 'POST', 'get-area', {
      auth: false,
      body: { country_id: '101', state_id: '1', city_id: '1' },
      description: 'Public. No Authorization header. Body: country_id, state_id and city_id.',
    }),
  ],
});

// ── Customer ────────────────────────────────────────────────
folders.push({
  name: '06 Customer',
  item: [
    listReq('Customer List', 'customer/list', { customer_type_id: 0 }),
    req('Customer Type List', 'POST', 'customer/type/list', {
      auth: false,
      body: {},
      description: 'Public. No Authorization header. Returns all active customer types.',
    }),
    req('Customer Add/Edit', 'POST', 'customer/add_edit', {
      body: {
        id: 0,
        customer_type_id: 1,
        customer_name: 'Test Customer',
        email: 'customer@example.com',
        phone: '9876543210',
        whatsapp: '9876543210',
        gstin: '',
        address: 'Rajkot',
        pincode: '360001',
        country_id: 1,
        state_id: 1,
        city_id: 1,
        area_id: 0,
        price_list_id: 0,
        tracking_latitude: '22.2540336',
        tracking_longitude: '70.789399',
        tracking_address: '',
      },
    }),
    deleteReq('Customer Delete', 'customer/delete'),
  ],
});

// ── Inquiry ─────────────────────────────────────────────────
folders.push({
  name: '07 Inquiry',
  item: [
    listReq('Inquiry List', 'inquiry/list', {
      inquiry_status_id: 0,
      follow_up_status_id: 0,
      inquiry_source_id: 0,
    }),
    req('Get Inquiry Status', 'POST', 'get-inquiry-status', { body: {} }),
    req('Get Source Of Inquiry', 'POST', 'get-source-of-inquiry', { body: {} }),
    req('Get Followup Status', 'POST', 'get-followup-status', { body: {} }),
    req('Get Followup Reason', 'POST', 'get-followup-reason', { body: {} }),
    req('Team Person List', 'POST', 'team-person/list', { body: {} }),
    req('Inquiry Add/Edit', 'POST', 'inquiry/add_edit', {
      body: {
        id: 0,
        inquiry_no: '',
        inquiry_date: '2026-12-09',
        customer_name: 'Lead Name',
        company_name: 'Lead Co',
        email: '',
        phone: '9876543210',
        whatsapp: '9876543210',
        country_id: 1,
        state_id: 1,
        city_id: 1,
        area_id: 0,
        address: '',
        requirement_details: 'Need quotation',
        inquiry_status_id: 1,
        follow_up_status_id: 0,
        inquiry_source_id: 1,
        follow_up_date: '2026-12-10',
        assign_to: 0,
        customer_id: 0,
        tracking_latitude: '22.2540336',
        tracking_longitude: '70.789399',
        tracking_address: '',
        products: [
          {
            product_id: 1,
            variant_id: 0,
            qty: 1,
            unit: 'Pcs',
            rate: 0,
          },
        ],
      },
    }),
    req('Inquiry Update Status', 'POST', 'inquiry/update-status', {
      body: {
        id: '1',
        inquiry_status_id: '2',
      },
    }),
    deleteReq('Inquiry Delete', 'inquiry/delete'),
  ],
});

// ── Follow Up ───────────────────────────────────────────────
folders.push({
  name: '08 Follow Up',
  item: [
    listReq('Follow Up List', 'follow-up/list', {
      follow_up_status_id: 0,
      assign_to: 0,
    }),
    req('Follow Up Add/Edit', 'POST', 'follow-up/add_edit', {
      body: {
        id: 0,
        inquiry_id: 1,
        follow_up_date: '2026-12-10',
        follow_up_status_id: 1,
        follow_up_reason_id: 1,
        remarks: 'Called customer',
        next_follow_up_date: '2026-12-12',
        assign_to: 0,
        tracking_latitude: '22.2540336',
        tracking_longitude: '70.789399',
        tracking_address: '',
      },
    }),
    req('Follow Up Response Add', 'POST', 'follow-up/response-add', {
      body: {
        edit_id: 1,
        platform: 'android',
        response_date_time: '2026-12-15 18:14:00',
        response_details: 'test',
        followup_action: 'End Follow-up',
        status_id: '1',
      },
    }),
    req('Follow Up Status Update', 'POST', 'follow-up/update-status', {
      body: {
        edit_id: 1,
        status_id: 2,
      },
    }),
  ],
});

// ── Visit ───────────────────────────────────────────────────
folders.push({
  name: '09 Visit',
  item: [
    listReq('Visit List', 'visit/list', { from_date: '', to_date: '' }),
    req('Visit Start', 'POST', 'visit/start', {
      body: {
        customer_id: 1,
        purpose: 'Demo',
        latitude: '22.3039',
        longitude: '70.8022',
        address: 'Customer site',
      },
    }),
    req('Visit End', 'POST', 'visit/end', {
      body: {
        id: 1,
        latitude: '22.3039',
        longitude: '70.8022',
        address: 'Customer site',
        remarks: 'Visit completed',
      },
    }),
    deleteReq('Visit Delete', 'visit/delete'),
  ],
});

// ── Product Masters ─────────────────────────────────────────
folders.push({
  name: '10 Product Masters',
  item: [
    listReq('Product Category List', 'product-category/list'),
    req('Product Category Add/Edit', 'POST', 'product-category/add_edit', {
      body: { edit_id: 0, platform: 'android', name: 'Industrial Machinery', status: 'active' },
      description: 'edit_id = 0 → add, > 0 → update. Returns the saved category row.',
    }),
    req('Product Category Delete', 'POST', 'product-category/delete', {
      body: { delete_id: 1 },
      description: 'Soft-delete by delete_id. Auth: Bearer {{token}}',
    }),

    listReq('Product Sub Category List', 'product-sub-category/list', {
      product_category_id: 1,
    }),
    req('Product Sub Category Add/Edit', 'POST', 'product-sub-category/add_edit', {
      body: {
        edit_id: 0,
        platform: 'android',
        product_category_id: 1,
        name: 'Air Compressors',
        status: 'active',
      },
      description: 'edit_id = 0 → add, > 0 → update. Name must be unique within the category. Returns the saved row.',
    }),
    deleteReq('Product Sub Category Delete', 'product-sub-category/delete'),

    req('Product Category All List (dropdown)', 'POST', 'product/category/list', {
      body: {},
    }),
    req('Product Sub Category All List (dropdown)', 'POST', 'product/sub-category/list', {
      body: { product_category_id: 1 },
    }),

    listReq('Product Variant Master List', 'product-variant/list'),
    req('Product Variant Add/Edit', 'POST', 'product-variant/add_edit', {
      body: { id: 0, name: 'Without Variant', sort_order: 1 },
    }),
    deleteReq('Product Variant Delete', 'product-variant/delete'),

    listReq('Tax List', 'tax/list'),
    req('Tax Add/Edit', 'POST', 'tax/add_edit', {
      body: { id: 0, name: 'GST 18%', rate: 18, sort_order: 1 },
    }),
    deleteReq('Tax Delete', 'tax/delete'),

    listReq('Master Unit List', 'master-unit/list'),
    req('Master Unit Add/Edit', 'POST', 'master-unit/add_edit', {
      body: { id: 0, name: 'Pcs', sort_order: 1 },
    }),
    deleteReq('Master Unit Delete', 'master-unit/delete'),

    listReq('Product List', 'product/list', {
      product_category_id: 0,
      product_subcategory_id: 0,
    }),
    req('Product Add/Edit', 'POST', 'product/add_edit', {
      description: 'edit_id = 0 → add, > 0 → update. Send as multipart/form-data with an `attachment` image file (jpg/png/webp) to upload a product image.',
      body: {
        edit_id: 0,
        platform: 'android',
        product_category_id: 1,
        product_sub_category_id: 1,
        product_name: '10 HP Industrial Air Compressor',
        product_tax_id: 1,
        unit_id: 1,
        display_unit_id: 1,
        hsn_code: '8414',
        status: 'active',
        variants: [
          {
            id: 0,
            variant_master_id: 2,
            name: '',
            code: 'VAR-002-A',
            price: 10000,
            description: '',
            weight: 0,
            min_stock_qty: 10,
            max_stock_qty: 100,
            including_gst: 0,
          },
        ],
      },
    }),
    req('Get Product And Variant', 'POST', 'get-product-and-variant', {
      body: {
        product_category_id: 0,
        product_subcategory_id: 0,
        search: '',
      },
    }),
    req('Get Product Info', 'POST', 'get-product-info', {
      body: { product_id: 1, variant_id: 0 },
    }),
    req('Get Price Lists', 'POST', 'get-price-lists', { body: {} }),
  ],
});

// ── Sales helpers ───────────────────────────────────────────
folders.push({
  name: '11 Sales Helpers',
  item: [
    req('Get Order Status List', 'POST', 'get-status', { body: {} }),
    req('Get Transport By', 'POST', 'get-transportby', {
      auth: false,
      body: {},
      description: 'Public. No Authorization header. Returns all active Transport By rows.',
    }),
    req('Get Transport Details', 'POST', 'get-transport-details', {
      auth: false,
      body: {},
      description: 'Public. No Authorization header. Returns all active transporter details. Optional body: { "transport_by_id": 1 }',
    }),
    req('Get Terms', 'POST', 'get-terms', {
      auth: false,
      body: {},
      description: 'Public. No Authorization header. Returns all active terms.',
    }),
    req('Get Terms Info', 'POST', 'get-terms-info', { body: { id: 1 } }),
  ],
});

// ── Quotation v2 ────────────────────────────────────────────
const quoItem = {
  product_id: 1,
  variant_id: 0,
  product_name: 'Sample Product',
  hsn: '',
  unit: 'Pcs',
  qty: 1,
  rate: 1000,
  gst_rate: 18,
  description: '',
};

folders.push({
  name: '12 Quotation (v2)',
  item: [
    listReq('Quotation List', 'v2/quotation/list', {
      status: '',
      from_date: '',
      to_date: '',
    }),
    req('Quotation Detail', 'POST', 'v2/quotation/detail', {
      body: { id: 1 },
    }),
    req('Quotation Add/Edit', 'POST', 'v2/quotation/add_edit', {
      body: {
        id: 0,
        quotation_date: '2026-12-09',
        customer_id: 1,
        inquiry_id: 0,
        apply_gst: 1,
        transport_by: '',
        transporter_detail: '',
        transport_charges: 0,
        freight_charges: 0,
        terms_condition_id: 0,
        remarks: '',
        billing_address: '',
        shipping_address: '',
        items: [quoItem],
      },
    }),
    req('Quotation Approve Status', 'POST', 'v2/quotation/approve_status', {
      body: { id: 1, status: 'approve' },
    }),
    deleteReq('Quotation Delete', 'v2/quotation/delete'),
    req('Quotation Download PDF', 'POST', 'v2/quotation/download_pdf', {
      body: { id: 1, without_price: '0' },
      description: 'without_price=1 → PDF without rates / amounts / totals',
    }),
  ],
});

// ── Sales Order v2 ──────────────────────────────────────────
folders.push({
  name: '13 Sales Order (v2)',
  item: [
    listReq('Sales Order List', 'v2/sales-order/list', {
      status: '',
      from_date: '',
      to_date: '',
    }),
    req('Sales Order Detail', 'POST', 'v2/sales-order/detail', {
      body: { id: 1 },
    }),
    req('Sales Order Add/Edit', 'POST', 'v2/sales-order/add_edit', {
      body: {
        id: 0,
        sales_order_date: '2026-12-09',
        customer_id: 1,
        quotation_id: 0,
        inquiry_id: 0,
        apply_gst: 1,
        tracking_latitude: '22.2540336',
        tracking_longitude: '70.789399',
        tracking_address: '',
        transport_by: '',
        transporter_detail: '',
        transport_charges: 0,
        freight_charges: 0,
        terms_condition_id: 0,
        remarks: '',
        billing_address: '',
        shipping_address: '',
        items: [quoItem],
      },
    }),
    req('Sales Order Approve Status', 'POST', 'v2/sales-order/approve_status', {
      body: { id: 1, next_status_id: 2 },
      description: 'Change sales status (e.g. Pending → Approve)',
    }),
    deleteReq('Sales Order Delete', 'v2/sales-order/delete'),
    req('Sales Order Download PDF', 'POST', 'v2/sales-order/download_pdf', {
      body: { id: 1, without_price: '0' },
      description: 'without_price=1 → PDF without rates / amounts / totals',
    }),
  ],
});

// ── Recording ───────────────────────────────────────────────
folders.push({
  name: '14 Recording',
  item: [
    {
      name: 'Upload Recording',
      request: {
        method: 'POST',
        header: [
          { key: 'Authorization', value: 'Bearer {{token}}', type: 'text' },
          { key: 'Accept', value: 'application/json', type: 'text' },
        ],
        body: {
          mode: 'formdata',
          formdata: [
            { key: 'inquiry_id', value: '1', type: 'text' },
            { key: 'follow_up_id', value: '0', type: 'text' },
            { key: 'duration', value: '30', type: 'text' },
            {
              key: 'file',
              type: 'file',
              src: [],
              description: 'Audio recording file',
            },
          ],
        },
        url: urlParts('recording/store'),
        description: 'Multipart upload for call recording',
      },
      response: [],
    },
  ],
});

const collection = {
  info: {
    _postman_id: 'rsmith-mobile-api-001',
    name: 'RSmith Mobile API',
    description:
      'RSmith Mobile API — Flutter ApiEndPoints collection.\n\n' +
      'Base: {{base_url}}api/\n' +
      'Auth: Authorization: Bearer {{token}} (from Login)\n\n' +
      'Local: http://localhost/RSmith/\n' +
      'Set collection variables: base_url, token, app_key',
    schema: 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
  },
  variable: [
    { key: 'base_url', value: 'http://localhost/RSmith/' },
    { key: 'token', value: '' },
    { key: 'app_key', value: '' },
  ],
  item: [
    {
      name: '00 Login (save token)',
      event: [
        {
          listen: 'test',
          script: {
            type: 'text/javascript',
            exec: [
              "try {",
              "  var json = pm.response.json();",
              "  var token = (json && (json.token || (json.data && json.data.token))) || '';",
              "  if (token) { pm.collectionVariables.set('token', token); }",
              "} catch (e) {}",
            ],
          },
        },
      ],
      request: {
        method: 'POST',
        header: PUBLIC,
        body: bodyRaw({
          username: 'ADMIN',
          password: 'your_password',
          device_details: 'postman',
          device_token: '',
        }),
        url: urlParts('login'),
        description: 'Run first — auto-saves {{token}} from response.',
      },
      response: [],
    },
    ...folders,
  ],
};

const out = path.join(__dirname, 'RSmith_Mobile_API.postman_collection.json');
fs.writeFileSync(out, JSON.stringify(collection, null, 2), 'utf8');
console.log('Wrote', out);
console.log('Folders:', folders.length, '| Top items:', collection.item.length);
