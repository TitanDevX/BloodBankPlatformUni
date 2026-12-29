import { useEffect, useRef, useState } from "react";
import { api } from "../lib/api.js";
import FormError from "./FormError.jsx";

function roleLabel(assignment) {
  return `${assignment.role.display_name} · ${assignment.blood_bank?.display_name || assignment.hospital?.display_name || "Network"}`;
}

async function loadOrganizationOptions(path) {
  const organizations = [];
  let page = 1;
  let total;
  do {
    const result = await api(`${path}?per_page=100&page=${page}`);
    if (result.data.length === 0) break;
    organizations.push(...result.data);
    total = result.meta.total;
    page += 1;
  } while (organizations.length < total);
  return organizations;
}

function StaffForm({
  staff,
  roles,
  banks,
  hospitals,
  session,
  onSaved,
  onCancel,
}) {
  const activeAssignments =
    staff?.assignments.filter((item) => !item.removed_at) || [];
  const [assignmentId, setAssignmentId] = useState(
    activeAssignments[0]?.id || "",
  );
  const assignment = activeAssignments.find(
    (item) => item.id === Number(assignmentId),
  );
  const [roleId, setRoleId] = useState(
    assignment?.role.id || (staff ? "" : roles[0]?.id || ""),
  );
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(null);
  const message = useRef(null);
  const role = roles.find((item) => item.id === Number(roleId));
  const context = session.assignments.find(
    (item) => item.id === session.active_assignment_id,
  );
  const isNetwork = session.permissions.includes("organizations.manage");

  function selectAssignment(event) {
    const id = Number(event.target.value);
    setAssignmentId(id);
    setRoleId(activeAssignments.find((item) => item.id === id)?.role.id || "");
  }

  async function save(event) {
    event.preventDefault();
    const fields = new FormData(event.currentTarget);
    const body = { name: fields.get("name"), email: fields.get("email") };
    if (staff) body.active = fields.get("active") === "on";
    else body.password = fields.get("password");
    if (roleId) {
      body.role_id = Number(roleId);
      if (staff && assignmentId) body.assignment_id = Number(assignmentId);
      if (role?.scope === "bank")
        body.blood_bank_id = isNetwork
          ? Number(fields.get("blood_bank_id"))
          : context?.blood_bank?.id;
      if (role?.scope === "hospital")
        body.hospital_id = Number(fields.get("hospital_id"));
    }
    // Editing a name or email should not replace an unchanged assignment.
    if (
      staff &&
      assignment &&
      body.role_id === assignment.role.id &&
      body.blood_bank_id === assignment.blood_bank?.id &&
      body.hospital_id === assignment.hospital?.id
    ) {
      delete body.role_id;
      delete body.assignment_id;
      delete body.blood_bank_id;
      delete body.hospital_id;
    }
    setBusy(true);
    setError(null);
    try {
      await api(staff ? `/staff/${staff.id}` : "/staff", {
        method: staff ? "PATCH" : "POST",
        body,
      });
      onSaved(
        staff
          ? "Staff account updated."
          : "Staff account and assignment created.",
      );
    } catch (failure) {
      setError(failure);
      requestAnimationFrame(() => message.current?.focus());
    } finally {
      setBusy(false);
    }
  }

  return (
    <form className="management-panel data-form" onSubmit={save}>
      <h2>{staff ? "Update staff account" : "Add staff"}</h2>
      <FormError error={error} messageRef={message} />
      <label htmlFor="staff_name">Full name</label>
      <input
        id="staff_name"
        name="name"
        defaultValue={staff?.name || ""}
        required
        maxLength={255}
      />
      <label htmlFor="staff_email">Work email</label>
      <input
        id="staff_email"
        name="email"
        type="email"
        defaultValue={staff?.email || ""}
        required
        maxLength={255}
      />
      {!staff && (
        <>
          <label htmlFor="new_password">Initial password</label>
          <input
            id="new_password"
            name="password"
            type="password"
            autoComplete="new-password"
            required
          />
          <p className="small-note">
            Share this directly with the staff member using your approved
            process.
          </p>
        </>
      )}
      {staff && (
        <label className="checkbox-label">
          <input name="active" type="checkbox" defaultChecked={staff.active} />{" "}
          Account active
        </label>
      )}
      {staff && activeAssignments.length > 0 && (
        <>
          <label htmlFor="staff_assignment">Assignment to update</label>
          <select
            id="staff_assignment"
            value={assignmentId}
            onChange={selectAssignment}
          >
            {activeAssignments.map((item) => (
              <option key={item.id} value={item.id}>
                {roleLabel(item)}
              </option>
            ))}
          </select>
        </>
      )}
      <label htmlFor="staff_role">Role</label>
      <select
        id="staff_role"
        value={roleId}
        onChange={(event) => setRoleId(event.target.value)}
        required={!staff || activeAssignments.length > 0}
      >
        <option value="" disabled={!staff || activeAssignments.length > 0}>
          {staff && activeAssignments.length === 0
            ? "Keep no active assignment"
            : "Select a role"}
        </option>
        {(!staff || activeAssignments.length > 0) &&
          roles.map((item) => (
            <option key={item.id} value={item.id}>
              {item.display_name}
            </option>
          ))}
      </select>
      {staff && activeAssignments.length === 0 && (
        <p className="small-note">
          This account has no active assignment. Saving updates its details
          without restoring access.
        </p>
      )}
      {role?.scope === "bank" &&
        (isNetwork ? (
          <>
            <label htmlFor="staff_bank">Blood bank</label>
            <select
              id="staff_bank"
              name="blood_bank_id"
              defaultValue={assignment?.blood_bank?.id || ""}
              key={`bank-${assignmentId}`}
              required
            >
              <option value="" disabled>
                Select a blood bank
              </option>
              {banks.map((bank) => (
                <option key={bank.id} value={bank.id}>
                  {bank.display_name}
                </option>
              ))}
            </select>
          </>
        ) : (
          <p className="panel-note">
            Blood bank: {context?.blood_bank?.display_name}
          </p>
        ))}
      {role?.scope === "hospital" && (
        <>
          <label htmlFor="staff_hospital">Hospital</label>
          <select
            id="staff_hospital"
            name="hospital_id"
            defaultValue={assignment?.hospital?.id || ""}
            key={`hospital-${assignmentId}`}
            required
          >
            <option value="" disabled>
              Select a hospital
            </option>
            {hospitals.map((hospital) => (
              <option key={hospital.id} value={hospital.id}>
                {hospital.display_name}
              </option>
            ))}
          </select>
        </>
      )}
      <p className="small-note">
        Changing a role keeps the old assignment in history.
      </p>
      <div className="form-actions">
        <button className="button primary" disabled={busy}>
          {busy ? "Saving…" : staff ? "Save changes" : "Create staff account"}
        </button>
        <button
          type="button"
          className="button secondary"
          onClick={onCancel}
          disabled={busy}
        >
          Cancel
        </button>
      </div>
    </form>
  );
}

export default function Staff({ session, onRefreshSession }) {
  const [result, setResult] = useState(null);
  const [roles, setRoles] = useState([]);
  const [banks, setBanks] = useState([]);
  const [hospitals, setHospitals] = useState([]);
  const [page, setPage] = useState(1);
  const [refresh, setRefresh] = useState(0);
  const [editor, setEditor] = useState(null);
  const [removal, setRemoval] = useState(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(null);
  const [notice, setNotice] = useState("");
  const message = useRef(null);
  const permissions = session.permissions;
  const isNetwork = permissions.includes("organizations.manage");

  useEffect(() => {
    let cancelled = false;
    setResult(null);
    setError(null);
    setEditor(null);
    setRemoval(null);
    async function load() {
      try {
        const staff = await api(`/staff?page=${page}`);
        const availableRoles = await api("/roles");
        let bankList = [],
          hospitalList = [];
        if (isNetwork) {
          bankList = await loadOrganizationOptions("/blood-banks");
          hospitalList = await loadOrganizationOptions("/hospitals");
        }
        if (!cancelled) {
          setResult(staff);
          setRoles(availableRoles.data);
          setBanks(bankList);
          setHospitals(hospitalList);
        }
      } catch (failure) {
        if (!cancelled) setError(failure);
      }
    }
    load();
    return () => {
      cancelled = true;
    };
  }, [page, refresh, isNetwork, session.active_assignment_id]);

  function saved(text) {
    setNotice(text);
    setEditor(null);
    setRefresh((value) => value + 1);
    onRefreshSession();
  }

  async function removeAssignment() {
    setBusy(true);
    setError(null);
    try {
      await api(`/assignments/${removal.id}`, { method: "DELETE" });
      setRemoval(null);
      saved("Assignment removed. The account and its history are retained.");
    } catch (failure) {
      setError(failure);
      requestAnimationFrame(() => message.current?.focus());
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="workspace-page">
      <div className="management-heading">
        <div>
          <p className="eyebrow">Staff access</p>
          <h1>Staff accounts</h1>
        </div>
        {result && permissions.includes("staff.create") && (
          <button
            className="button primary"
            onClick={() => {
              setEditor({ mode: "create" });
              setNotice("");
            }}
          >
            Add staff
          </button>
        )}
      </div>
      <p className="page-intro">
        Accounts and assignments you are authorized to manage. Removing an
        assignment does not delete its history.
      </p>
      <FormError error={error} messageRef={message} />
      {notice && (
        <p role="status" className="success-message">
          {notice}
        </p>
      )}
      {removal && (
        <div
          className="confirmation-panel"
          role="region"
          aria-label="Confirm assignment removal"
        >
          <h2>Remove this assignment?</h2>
          <p>
            {removal.staffName} · {roleLabel(removal)}
          </p>
          <p>Access through this assignment will stop immediately.</p>
          <div className="form-actions">
            <button
              className="button primary"
              disabled={busy}
              onClick={removeAssignment}
            >
              Confirm removal
            </button>
            <button
              className="button secondary"
              disabled={busy}
              onClick={() => setRemoval(null)}
            >
              Keep assignment
            </button>
          </div>
        </div>
      )}
      {editor && (
        <StaffForm
          key={editor.staff?.id || "new"}
          staff={editor.staff}
          roles={roles}
          banks={banks}
          hospitals={hospitals}
          session={session}
          onSaved={saved}
          onCancel={() => setEditor(null)}
        />
      )}
      {!result && !error && (
        <p role="status" className="panel-note">
          Loading staff accounts…
        </p>
      )}
      {!result && error && (
        <button
          className="button secondary"
          onClick={() => setRefresh((value) => value + 1)}
        >
          Try again
        </button>
      )}
      {result?.data.length === 0 && (
        <p className="panel-note">No staff accounts in this scope.</p>
      )}
      <div className="staff-list">
        {result?.data.map((staff) => (
          <article className="record-card staff-card" key={staff.id}>
            <div className="staff-card-heading">
              <div>
                <h2>{staff.name}</h2>
                <p>{staff.email}</p>
                <span
                  className={`account-badge ${staff.active ? "active" : "inactive"}`}
                >
                  {staff.active ? "Active account" : "Inactive account"}
                </span>
              </div>
              {permissions.includes("staff.update") && (
                <button
                  className="button secondary"
                  onClick={() => {
                    setEditor({ staff });
                    setNotice("");
                  }}
                >
                  Update {staff.name}
                </button>
              )}
            </div>
            <ul className="assignment-list">
              {staff.assignments.map((assignment) => (
                <li key={assignment.id}>
                  <div>
                    <strong>{roleLabel(assignment)}</strong>
                    <p className="small-note">
                      {assignment.removed_at
                        ? "Removed · retained in history"
                        : "Active assignment"}
                    </p>
                  </div>
                  {!assignment.removed_at &&
                    assignment.blood_bank &&
                    permissions.includes("staff.remove") &&
                    (isNetwork ||
                      !["bank_hrm", "bank_administrator"].includes(
                        assignment.role.code,
                      )) && (
                      <button
                        className="text-button"
                        aria-label={`Remove assignment for ${staff.name}, ${assignment.role.display_name}`}
                        onClick={() =>
                          setRemoval({ ...assignment, staffName: staff.name })
                        }
                      >
                        Remove assignment
                      </button>
                    )}
                </li>
              ))}
            </ul>
          </article>
        ))}
      </div>
      {result && (
        <div className="pagination">
          <button
            className="button secondary"
            disabled={page <= 1}
            onClick={() => setPage(page - 1)}
          >
            Previous
          </button>
          <span>Page {page}</span>
          <button
            className="button secondary"
            disabled={page * result.meta.per_page >= result.meta.total}
            onClick={() => setPage(page + 1)}
          >
            Next
          </button>
        </div>
      )}
    </section>
  );
}
