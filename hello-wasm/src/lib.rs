use wasm_bindgen::prelude::*;

#[wasm_bindgen]
pub fn hello_world() -> String {
    "Hello World".to_owned()
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn writes_the_expected_message() {
        assert_eq!(hello_world(), "Hello World");
    }
}
