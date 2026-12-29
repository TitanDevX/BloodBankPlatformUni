export default function FormError({ error, messageRef }) {
  if (!error) return null;
  return (
    <div className="form-message" role="alert" tabIndex={-1} ref={messageRef}>
      <p>{error.message}</p>
      {Object.entries(error.fields || {}).length > 0 && (
        <ul>
          {Object.entries(error.fields).map(([field, messages]) => (
            <li key={field}>
              {field.replaceAll("_", " ")}:{" "}
              {Array.isArray(messages) ? messages.join(" ") : messages}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
